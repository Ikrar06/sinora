<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Exceptions\TopicChangeRejected;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\TopicEditing;
use App\Models\Meeting;
use App\Models\MinuteItem;
use App\Models\Topic;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Kelola topik di editor (KF-23): ubah nama, gabungkan, dan pisahkan topik
 * hasil deteksi. Hanya topik yang dipakai butir versi kerja yang tampil.
 * Setelah berubah, editor diberi tahu lewat event `topik-diubah`.
 */
class TopicManager extends Component
{
    public Meeting $meeting;

    /** Aksi yang sedang terbuka: rename, merge, atau split. */
    public ?string $mode = null;

    public ?int $topicId = null;

    public string $title = '';

    public ?int $targetId = null;

    /** @var list<int> */
    public array $splitItems = [];

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    public function open(string $mode, int $topicId): void
    {
        $this->authorize('editMinute', $this->meeting);
        abort_unless(in_array($mode, ['rename', 'merge', 'split'], true), 404);

        $topic = $this->topic($topicId);
        $this->resetErrorBag();
        $this->mode = $mode;
        $this->topicId = $topic->id;
        $this->title = $mode === 'rename' ? $topic->title : '';
        $this->targetId = null;
        $this->splitItems = [];
    }

    public function cancel(): void
    {
        $this->reset('mode', 'topicId', 'title', 'targetId', 'splitItems');
        $this->resetErrorBag();
    }

    public function rename(TopicEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);
        $topic = $this->topic((int) $this->topicId);

        $this->attempt(function () use ($editing, $topic): void {
            if ($editing->rename($topic, $this->title, $this->user())) {
                Flux::toast(variant: 'success', text: 'Nama topik diubah.');
            }
        });
    }

    public function merge(TopicEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);
        $from = $this->topic((int) $this->topicId);

        if ($this->targetId === null) {
            $this->addError('targetId', 'Pilih topik tujuan.');

            return;
        }
        $into = $this->topic($this->targetId);

        $this->attempt(function () use ($editing, $from, $into): void {
            $moved = $editing->merge($from, $into, $this->user());
            Flux::toast(variant: 'success', text: "Topik digabungkan ke \"{$into->title}\". {$moved} butir dipindahkan.");
        });
    }

    public function split(TopicEditing $editing): void
    {
        $this->authorize('editMinute', $this->meeting);
        $topic = $this->topic((int) $this->topicId);

        $this->attempt(function () use ($editing, $topic): void {
            $new = $editing->split($topic, array_map(intval(...), $this->splitItems), $this->title, $this->user());
            Flux::toast(variant: 'success', text: "Topik baru \"{$new->title}\" dibuat.");
        });
    }

    public function render(): View
    {
        $minuteId = $this->meeting->fresh()?->current_minute_id;

        /** @var Collection<int, MinuteItem> $items */
        $items = $minuteId === null ? new Collection : MinuteItem::query()
            ->where('minute_id', $minuteId)
            ->whereNotNull('topic_id')
            ->orderBy('section')->orderBy('position')
            ->get(['id', 'topic_id', 'section', 'text']);
        $byTopic = $items->groupBy('topic_id');

        $topics = $this->meeting->topics()
            ->whereIn('id', $byTopic->keys())
            ->orderBy('position')->orderBy('id')
            ->get();

        return view('livewire.editor.topic-manager', [
            'topics' => $topics,
            'itemsByTopic' => $byTopic,
            'speakers' => SpeakerNames::fromSpeakers($this->meeting->speakers),
        ]);
    }

    private function attempt(callable $change): void
    {
        try {
            $change();
            $this->cancel();
            $this->dispatch('topik-diubah');
        } catch (TopicChangeRejected $e) {
            $this->addError('title', $e->getMessage());
        } catch (MinuteNotEditable) {
            Flux::toast(variant: 'danger', text: 'Versi notula ini sudah disimpan atau diajukan, jadi topiknya tidak dapat diubah. Muat ulang halaman untuk membuka versi kerja terbaru.');
        }
    }

    private function topic(int $id): Topic
    {
        return $this->meeting->topics()->whereKey($id)->firstOrFail();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
