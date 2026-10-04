<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Ai\PlaybackUrl;
use App\Domain\Notulensi\Exceptions\InvalidSpeakerChange;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\SpeakerMapping as Mapping;
use App\Models\Meeting;
use App\Models\Speaker;
use App\Models\TranscriptSegment;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Pemetaan pembicara (UC-06, KF-09, ROLE_A_WEB.md A6.6): label hasil
 * diarisasi dengan total waktu bicara dan cuplikan audio; notulis memberi
 * nama dan jabatan (dari pengguna terdaftar, saran AI, atau diketik),
 * menggabungkan dua label, dan memindahkan satu segmen. Teks transkrip tidak
 * diubah. Pemetaan terkunci bersama notula (`MeetingPolicy::editMinute`).
 */
class SpeakerMapping extends Component
{
    public Meeting $meeting;

    /** Pembicara yang sedang dipetakan. */
    #[Locked]
    public ?int $editingId = null;

    /** Pembicara yang daftar segmennya terbuka. */
    #[Locked]
    public ?int $openId = null;

    public string $name = '';

    public string $title = '';

    /** Pengguna terdaftar yang dipilih, '' bila tidak ada. */
    public string $userId = '';

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:'.Mapping::MAX_NAME],
            'title' => ['nullable', 'string', 'max:'.Mapping::MAX_NAME],
            'userId' => ['nullable', Rule::exists('users', 'id')->where('is_active', true)],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'name' => 'nama',
            'title' => 'jabatan',
            'userId' => 'pengguna terdaftar',
        ];
    }

    public function edit(int $speakerId): void
    {
        $this->authorize('editMinute', $this->meeting);

        $speaker = $this->speaker($speakerId);
        $this->resetValidation();
        $this->editingId = $speaker->id;
        $this->name = (string) ($speaker->name ?? $speaker->suggested_name ?? '');
        $this->title = (string) $speaker->title;
        $this->userId = $speaker->user_id === null ? '' : (string) $speaker->user_id;
    }

    /**
     * Mengisi nama dan jabatan dari akun yang dipilih.
     */
    public function updatedUserId(string $value): void
    {
        $user = $value === '' ? null : $this->activeUser($value);

        if ($user !== null) {
            $this->name = $user->name;
            $this->title = (string) $user->jabatan;
        }
    }

    public function save(Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);
        abort_if($this->editingId === null, 404);

        $this->name = self::normalize($this->name);
        $this->title = self::normalize($this->title);
        $this->validate();

        $speaker = $this->speaker($this->editingId);
        $user = $this->userId === '' ? null : $this->activeUser($this->userId);

        if ($this->attempt(fn () => $mapping->map($speaker, $this->name, $this->title === '' ? null : $this->title, $user, $this->user()))) {
            $this->cancel();
        }
    }

    public function cancel(): void
    {
        $this->reset('editingId', 'name', 'title', 'userId');
        $this->resetValidation();
    }

    public function useSuggestion(int $speakerId, Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);

        $speaker = $this->speaker($speakerId);
        $suggested = self::normalize((string) $speaker->suggested_name);
        abort_if($suggested === '', 404);

        $this->attempt(fn () => $mapping->map($speaker, $suggested, $speaker->title, $speaker->user, $this->user()));
    }

    public function clear(int $speakerId, Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->attempt(fn () => $mapping->clear($this->speaker($speakerId), $this->user()));
    }

    public function merge(int $sourceId, int $targetId, Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);

        $source = $this->speaker($sourceId);
        $target = $this->speaker($targetId);

        if ($this->attempt(fn () => $mapping->merge($source, $target, $this->user()))) {
            $this->cancel();
            Flux::toast(variant: 'success', text: "{$source->label} digabungkan ke {$target->label}.");
        }
    }

    public function unmerge(int $speakerId, Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);

        $this->attempt(fn () => $mapping->unmerge($this->speaker($speakerId), $this->user()));
    }

    public function toggleSegments(int $speakerId): void
    {
        $this->openId = $this->openId === $speakerId ? null : $this->speaker($speakerId)->id;
    }

    public function moveSegment(int $segmentId, int $targetId, Mapping $mapping): void
    {
        $this->authorize('editMinute', $this->meeting);

        $segment = TranscriptSegment::query()->where('meeting_id', $this->meeting->id)->findOrFail($segmentId);
        $target = $this->speaker($targetId);

        $this->attempt(fn () => $mapping->moveSegment($segment, $target, $this->user()));
    }

    public function render(): View
    {
        $speakers = $this->meeting->speakers()
            ->withCount('segments')
            ->orderByRaw('merged_into_id is not null')
            ->orderByDesc('talk_time_ms')
            ->orderBy('id')
            ->get();

        return view('livewire.editor.speaker-mapping', [
            'speakers' => $speakers,
            'names' => SpeakerNames::fromSpeakers($speakers),
            'targets' => $speakers->whereNull('merged_into_id')->values(),
            'openSegments' => $this->openId === null ? collect() : TranscriptSegment::query()
                ->where('meeting_id', $this->meeting->id)
                ->where('speaker_id', $this->openId)
                ->orderBy('seq')
                ->get(['id', 'seq', 'start_ms', 'end_ms', 'text_clean']),
            'users' => User::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'jabatan']),
            'canEdit' => Gate::allows('editMinute', $this->meeting),
            'playbackUrl' => app(PlaybackUrl::class)->forMeeting($this->meeting, request()->getHost()),
        ])->title('Pemetaan Pembicara');
    }

    private function speaker(int $speakerId): Speaker
    {
        return $this->meeting->speakers()->findOrFail($speakerId);
    }

    private function activeUser(string $id): ?User
    {
        return User::query()->where('is_active', true)->whereKey($id)->first();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @return bool false bila perubahan ditolak (pesan tampil sebagai toast)
     */
    private function attempt(callable $change): bool
    {
        try {
            $change();

            return true;
        } catch (InvalidSpeakerChange $e) {
            Flux::toast(variant: 'danger', text: $e->getMessage());

            return false;
        }
    }

    private static function normalize(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }
}
