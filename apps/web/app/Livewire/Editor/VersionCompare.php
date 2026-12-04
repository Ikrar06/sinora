<?php

namespace App\Livewire\Editor;

use App\Domain\Notulensi\Exceptions\MinuteNotEditable;
use App\Domain\Notulensi\Formatters\SpeakerNames;
use App\Domain\Notulensi\Services\MinuteVersions;
use App\Domain\Notulensi\Services\VersionComparison;
use App\Models\Meeting;
use App\Models\Minute;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Bandingkan dan pulihkan versi notula (KF-12). Bawaan: versi tersimpan
 * terakhir dibandingkan dengan notula aktif.
 */
class VersionCompare extends Component
{
    public Meeting $meeting;

    #[Url(as: 'dari')]
    public ?int $from = null;

    #[Url(as: 'ke')]
    public ?int $to = null;

    #[Url(as: 'semua')]
    public bool $showSame = false;

    public function mount(Meeting $meeting): void
    {
        $this->meeting = $meeting;
        $versions = $meeting->minutes()->pluck('version')->all();
        abort_if($versions === [], 404);

        $current = $meeting->currentMinute->version ?? max($versions);
        $this->to = in_array($this->to, $versions, true) ? $this->to : $current;
        if (! in_array($this->from, $versions, true) || $this->from === $this->to) {
            $older = array_filter($versions, fn (int $v): bool => $v < (int) $this->to);
            $this->from = $older === [] ? $this->to : max($older);
        }
    }

    public function restore(MinuteVersions $versions): void
    {
        $this->authorize('editMinute', $this->meeting);
        $source = $this->minute((int) $this->from);
        abort_if($source->saved_at === null, 404);

        try {
            $working = $versions->restore($this->meeting, $source, $this->user());
        } catch (MinuteNotEditable) {
            Flux::toast(variant: 'danger', text: 'Versi kerja sudah diajukan atau disimpan dari tab lain. Muat ulang halaman.');

            return;
        }

        Flux::toast(variant: 'success', text: "Isi versi {$source->version} dipulihkan ke versi kerja {$working->version}.");
        $this->redirectRoute('meetings.editor', $this->meeting, navigate: true);
    }

    public function render(VersionComparison $comparison): View
    {
        $minutes = $this->meeting->minutes()->with('creator:id,name')->get();
        $old = $this->minute((int) $this->from);
        $new = $this->minute((int) $this->to);
        $speakers = SpeakerNames::fromSpeakers($this->meeting->speakers);

        $result = $comparison->compare($old, $new, $speakers);
        if (! $this->showSame) {
            $result['sections'] = array_values(array_filter(array_map(
                fn (array $group): array => ['section' => $group['section'], 'rows' => array_values(array_filter($group['rows'], fn (array $row): bool => $row['status'] !== 'same'))],
                $result['sections'],
            ), fn (array $group): bool => $group['rows'] !== []));
        }

        return view('livewire.editor.version-compare', [
            'minutes' => $minutes,
            'old' => $old,
            'new' => $new,
            'result' => $result,
            'canRestore' => $old->saved_at !== null && $old->id !== $this->meeting->current_minute_id
                && Gate::allows('editMinute', $this->meeting),
            'currentId' => $this->meeting->current_minute_id,
        ])->title('Bandingkan Versi Notula');
    }

    private function minute(int $version): Minute
    {
        return $this->meeting->minutes()->where('version', $version)->firstOrFail();
    }

    private function user(): User
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
