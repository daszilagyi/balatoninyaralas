<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * @property UserRole $role
 * @property bool $mcp_can_publish
 * @property bool $mcp_can_read_leads
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, OAuthenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'editor',
        'mcp_can_publish' => false,
        'mcp_can_read_leads' => false,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'mcp_can_publish' => 'boolean',
            'mcp_can_read_leads' => 'boolean',
        ];
    }

    /**
     * Kemény kapu: csak az ADMIN_EMAILS listában szereplő címek léphetnek be.
     */
    public function canAccessPanel(Panel $panel): bool
    {
        return in_array(strtolower($this->email), config('site.admin_emails'), true);
    }

    public function isAdmin(): bool
    {
        return $this->role === UserRole::Admin;
    }

    /** A Claude-ja (MCP) lekérheti-e a leadek személyes adatait: csak adminisztrátor, külön joggal. */
    public function canReadLeadsViaMcp(): bool
    {
        return $this->isAdmin() && $this->mcp_can_read_leads;
    }
}
