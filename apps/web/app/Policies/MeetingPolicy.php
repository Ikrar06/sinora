<?php

namespace App\Policies;

use App\Enums\AiJobStatus;
use App\Enums\MinuteStatus;
use App\Enums\UserRole;
use App\Models\Meeting;
use App\Models\User;

/**
 * Akses rapat per peran (KF-02, KNF-03, ROLE_A_WEB.md A6.11): notulis hanya
 * rapat yang ia catat atau buat, pimpinan hanya rapat yang ia pimpin,
 * administrator semua. Data rapat bisa diubah selama belum Final (SRS UC-02).
 * Daftar rapat memakai aturan lihat yang sama lewat `Meeting::visibleTo()`.
 */
class MeetingPolicy
{
    public function view(User $user, Meeting $meeting): bool
    {
        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Notulis => $this->isOwnedBy($meeting, $user),
            UserRole::Pimpinan => $meeting->chair()->is($user),
        };
    }

    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Notulis, UserRole::Admin);
    }

    public function update(User $user, Meeting $meeting): bool
    {
        if ($meeting->status->isFinal()) {
            return false;
        }

        return $user->isAdmin()
            || ($user->hasRole(UserRole::Notulis) && $this->isOwnedBy($meeting, $user));
    }

    /**
     * Mengubah isi notula aktif (penyuntingan, konfirmasi bagian bertanda,
     * Simpan versi): hak ubah rapat, dan notula aktif adalah versi kerja
     * (draf, belum disimpan). Notula yang sudah diajukan untuk tanda tangan
     * atau final berubah lewat versi baru.
     */
    public function editMinute(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting)
            && $meeting->currentMinute?->isEditable() === true;
    }

    /**
     * Mengunggah rekaman dan memprosesnya menjadi draf (UC-04, UC-05): hak ubah
     * rapat, rapat belum punya notula (pemrosesan ulang belum didukung), dan
     * tidak ada pekerjaan AI yang sedang berjalan.
     */
    public function manageRecordings(User $user, Meeting $meeting): bool
    {
        return $this->update($user, $meeting)
            && ! $meeting->minutes()->exists()
            && ! $meeting->aiJobs()->whereIn('status', [AiJobStatus::Pending, AiJobStatus::Queued, AiJobStatus::Running])->exists();
    }

    /**
     * Menghapus audio rekaman dari layanan AI (KNF-07, IS-08): selama rapat belum final,
     * siapa pun yang berhak mengubah rapat; setelah final hanya admin (sejalan dengan
     * retensi audio). Tidak boleh selama ada pekerjaan AI yang masih berjalan.
     */
    public function deleteRecordings(User $user, Meeting $meeting): bool
    {
        if ($meeting->aiJobs()->whereIn('status', [AiJobStatus::Pending, AiJobStatus::Queued, AiJobStatus::Running])->exists()) {
            return false;
        }

        return $user->isAdmin() || $this->update($user, $meeting);
    }

    /**
     * Mengajukan versi kerja untuk ditandatangani (UC-08): hak ubah notula.
     * Syarat isi (tidak ada bagian bertanda, akun penanda tangan aktif)
     * diperiksa `MinuteSigning::submit()` agar alasannya bisa ditampilkan.
     */
    public function submitForSignature(User $user, Meeting $meeting): bool
    {
        return $this->editMinute($user, $meeting);
    }

    /**
     * Membuka halaman tanda tangan dan menandatangani: notulis rapat, atau
     * pimpinan rapat bila tanda tangannya diwajibkan. Notulis juga menjadi
     * perantara pimpinan yang menandatangani di perangkatnya.
     */
    public function sign(User $user, Meeting $meeting): bool
    {
        return $this->awaitingSignature($meeting)
            && ($meeting->secretary()->is($user)
                || ($meeting->require_chair_signature && $meeting->chair()->is($user)));
    }

    public function requestRevision(User $user, Meeting $meeting): bool
    {
        return $this->awaitingSignature($meeting)
            && $meeting->require_chair_signature
            && $meeting->chair()->is($user);
    }

    public function withdrawSubmission(User $user, Meeting $meeting): bool
    {
        return $this->awaitingSignature($meeting) && $this->update($user, $meeting);
    }

    /**
     * Menerbitkan ulang PDF setelah penerbitan otomatis gagal (UC-09): hak ubah
     * rapat selama notula masih menunggu terbit.
     */
    public function publish(User $user, Meeting $meeting): bool
    {
        return $this->awaitingSignature($meeting) && $this->update($user, $meeting);
    }

    /**
     * Membuat versi revisi dari notula final (KNF-06: final tidak diubah,
     * perubahan lewat versi baru): notulis pemilik rapat atau administrator.
     */
    public function revise(User $user, Meeting $meeting): bool
    {
        return $meeting->status->isFinal()
            && ($user->isAdmin() || ($user->hasRole(UserRole::Notulis) && $this->isOwnedBy($meeting, $user)));
    }

    private function awaitingSignature(Meeting $meeting): bool
    {
        return ! $meeting->status->isFinal()
            && $meeting->currentMinute?->status === MinuteStatus::AwaitingSignature;
    }

    private function isOwnedBy(Meeting $meeting, User $user): bool
    {
        return $meeting->secretary()->is($user) || $meeting->creator()->is($user);
    }
}
