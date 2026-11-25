<?php

namespace App\Models;

use App\Models\Curriculum\ProgramAssignment;
use Illuminate\Database\Eloquent\Factories\HasFactory;
// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens;
    use HasFactory;
    use Notifiable;
    use HasRoles;

    /** The access database connection (config `curriculum_access.connection`) when one is set. */
    public function getConnectionName()
    {
        return config('curriculum_access.connection') ?: parent::getConnectionName();
    }

    /** The programs explicitly assigned to this user (for chairs without a department). */
    public function curriculumPrograms(): HasMany
    {
        return $this->hasMany(ProgramAssignment::class);
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'must_change_password' => 'boolean',
        'deactivated_at' => 'datetime',
    ];

    /**
     * The user with this email, ignoring capitals and surrounding spaces. New accounts are stored in lowercase, but
     * accounts that existed before the module's own login (MD/32), e.g. from CAIS, may have capitals.
     */
    public static function findByEmail(string $email): ?self
    {
        return static::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->orderBy('id')->first();
    }

    /** Whether the Super Admin has deactivated this account (only enforced while the module's own login is on). */
    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }
}
