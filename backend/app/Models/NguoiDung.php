<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\RoutesNotifications;
use Laravel\Sanctum\HasApiTokens;

class NguoiDung extends Authenticatable
{
    // Keep notification routing without the default notifications-table relationship.
    use HasApiTokens, HasFactory, RoutesNotifications;

    protected $table = 'nguoi_dung';

    // The schema has no remember_token column.
    protected $rememberTokenName = '';

    // Role and account status must be assigned explicitly by trusted backend code.
    /** @var list<string> */
    protected $fillable = [
        'email',
        'password',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /** @return HasOne<HocSinh, $this> */
    public function hocSinh(): HasOne
    {
        return $this->hasOne(HocSinh::class, 'nguoi_dung_id', 'id');
    }

    /** @return HasOne<NhanVien, $this> */
    public function nhanVien(): HasOne
    {
        return $this->hasOne(NhanVien::class, 'nguoi_dung_id', 'id');
    }

    /** @return HasMany<HoSoDuHoc, $this> */
    public function hoSoDaChotGiayTo(): HasMany
    {
        return $this->hasMany(HoSoDuHoc::class, 'nguoi_chot_giay_to_id', 'id');
    }

    /** @return HasMany<GiayToHoSo, $this> */
    public function giayToDaCapNhat(): HasMany
    {
        return $this->hasMany(GiayToHoSo::class, 'nguoi_cap_nhat_id', 'id');
    }

    /** @return HasMany<TienDoHoSo, $this> */
    public function tienDoDaCapNhat(): HasMany
    {
        return $this->hasMany(TienDoHoSo::class, 'nguoi_cap_nhat_id', 'id');
    }

    /** @return HasMany<GhiChuHoSo, $this> */
    public function ghiChuDaTao(): HasMany
    {
        return $this->hasMany(GhiChuHoSo::class, 'nguoi_tao_id', 'id');
    }

    /** @return HasMany<YeuCauTuVan, $this> */
    public function yeuCauTuVan(): HasMany
    {
        return $this->hasMany(YeuCauTuVan::class, 'nguoi_dung_id', 'id');
    }

    /** @return HasMany<ThongBao, $this> */
    public function thongBao(): HasMany
    {
        return $this->hasMany(ThongBao::class, 'nguoi_nhan_id', 'id');
    }

    /** @return HasMany<TinTuc, $this> */
    public function tinTucDaTao(): HasMany
    {
        return $this->hasMany(TinTuc::class, 'nguoi_tao_id', 'id');
    }
}
