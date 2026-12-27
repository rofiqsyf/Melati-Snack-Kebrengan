<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $guarded = ['id'];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::saved(function ($user) {
            if (!app()->runningUnitTests()) {
                \App\Services\ReadmeSyncService::sync();
            }
        });

        static::deleted(function ($user) {
            if (!app()->runningUnitTests()) {
                \App\Services\ReadmeSyncService::sync();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status_aktif' => 'boolean',
        ];
    }

    public function peran()
    {
        return $this->belongsTo(Peran::class, 'peran_id');
    }

    public function unit()
    {
        return $this->belongsTo(UnitPendidikan::class, 'unit_id');
    }

    public function penugasan()
    {
        return $this->hasMany(PenugasanGuru::class, 'pengguna_id');
    }

    public function mataPelajaran()
    {
        return $this->hasManyThrough(
            MataPelajaran::class,
            PenugasanGuru::class,
            'pengguna_id',
            'id',
            'id',
            'mapel_id'
        );
    }

    public function usulanDiajukan()
    {
        return $this->hasMany(UsulanPerubahan::class, 'pengusul_id');
    }

    public function usulanDitinjau()
    {
        return $this->hasMany(UsulanPerubahan::class, 'peninjau_id');
    }

    public function jurnalMengajar()
    {
        return $this->hasMany(JurnalMengajar::class, 'guru_id');
    }

    public function jurnalKerja()
    {
        return $this->hasMany(JurnalKerja::class, 'user_id')->latest('tanggal_target');
    }

    public function notifikasi()
    {
        return $this->hasMany(Notifikasi::class, 'user_id')->latest();
    }

    public function adminChatThread()
    {
        return $this->hasOne(AdminChatThread::class, 'user_id');
    }

    public function unreadAdminChatCount(): int
    {
        if ($this->isSuperAdmin()) {
            return (int) AdminChatThread::sum('unread_for_admin');
        }

        if ($this->isAdmin() && $this->unit_id) {
            return (int) AdminChatThread::whereHas('user', fn($q) => $q->where('unit_id', $this->unit_id))
                ->sum('unread_for_admin');
        }

        return (int) ($this->adminChatThread?->unread_for_user ?? 0);
    }

    public function getAvatarImageAttribute(): ?string
    {
        if (!$this->avatar_url) {
            return null;
        }

        if (str_starts_with($this->avatar_url, 'http://') || str_starts_with($this->avatar_url, 'https://')) {
            return $this->avatar_url;
        }

        return \Illuminate\Support\Facades\Storage::disk('public')->url($this->avatar_url);
    }

    // Role helper methods
    public function isGuru(): bool
    {
        return str_contains(strtolower($this->peran?->nama_peran ?? ''), 'guru');
    }

    public function isKepalaSekolah(): bool
    {
        $role = strtolower($this->peran?->nama_peran ?? '');
        return str_contains($role, 'kepala') || str_contains($role, 'kepsek');
    }

    public function isWakaKurikulum(): bool
    {
        return str_contains(strtolower($this->peran?->nama_peran ?? ''), 'waka');
    }

    public function canReviewProposals(): bool
    {
        return $this->isKepalaSekolah() || $this->isWakaKurikulum();
    }

    public function isGuruOnly(): bool
    {
        return $this->isGuru()
            && !$this->isWakaKurikulum()
            && !$this->isKepalaSekolah()
            && !$this->isAdmin()
            && !$this->isYayasan();
    }

    public function isPembinaOnly(): bool
    {
        return $this->isPembina()
            && !$this->isGuru()
            && !$this->isWakaKurikulum()
            && !$this->isKepalaSekolah()
            && !$this->isAdmin()
            && !$this->isYayasan();
    }

    public function isYayasan(): bool
    {
        return str_contains(strtolower($this->peran?->nama_peran ?? ''), 'yayasan');
    }

    public function isAdmin(): bool
    {
        $role = strtolower($this->peran?->nama_peran ?? '');
        return str_contains($role, 'admin');
    }

    public function isSuperAdmin(): bool
    {
        if (!$this->isAdmin()) {
            return false;
        }
        $role = strtoupper($this->peran?->nama_peran ?? '');
        $unitCode = strtoupper($this->unit?->kode_unit ?? '');

        return str_contains($role, 'SMA')
            || str_contains($role, 'SUPERADMIN')
            || str_contains($unitCode, 'SMA');
    }

    public function isPembina(): bool
    {
        return str_contains(strtolower($this->peran?->nama_peran ?? ''), 'pembina');
    }

    public function canAccessAllUnits(): bool
    {
        return $this->isSuperAdmin() || $this->isYayasan();
    }

    public function getSegmentNameAttribute(): string
    {
        if ($this->unit) {
            return $this->unit->jenjang?->nama_jenjang ?? ($this->unit->kode_unit ? explode('-', $this->unit->kode_unit)[0] : 'Unit');
        }
        return 'Pusat Yayasan';
    }

    public function canManageUnit($unitId): bool
    {
        if ($this->canAccessAllUnits()) {
            return true;
        }

        if (!$this->unit_id || !$unitId) {
            return false;
        }

        return (int) $this->unit_id === (int) $unitId;
    }
}
