<?php

namespace App\Models;

use App\Support\Cpf;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable;

    // role  = nível de acesso administrativo (pastor/lider/membro)
    // tipo  = classificação pastoral (membro/visitante)

    /** Opções oferecidas no cadastro público de visitante (/sou-novo). */
    public const COMO_CONHECEU_OPCOES = [
        'Convite de um amigo',
        'Redes sociais',
        'Passei em frente',
        'Evento da igreja',
        'Outro',
    ];

    protected $fillable = [
        'name', 'email', 'password',
        'role_id', 'telefone', 'data_nascimento', 'disponibilidade', 'callmebot_apikey', 'is_superadmin',
        'tipo', 'batizado_aguas',
        'sexo', 'estado_civil', 'cpf',
        'como_conheceu', 'convidado_por_id', 'primeira_visita', 'observacoes_pastorais',
        'familia_id',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'data_nascimento' => 'date',
        'primeira_visita' => 'date',
        'autoriza_contato' => 'boolean',
        'autoriza_contato_em' => 'datetime',
        'batizado_aguas' => 'boolean',
        'is_pregador' => 'boolean',
        'disponibilidade' => 'array',
        'password' => 'hashed',
    ];

    /** Contadores do menu lateral (cache de 5 min) acompanham cadastros e exclusões na hora. */
    protected static function booted(): void
    {
        $limpar = fn () => Cache::deleteMultiple(['sidebar_total_visitantes', 'sidebar_novos_visitantes_mes', 'sidebar_aniversariantes']);
        static::saved($limpar);
        static::deleted($limpar);
    }

    public function setCpfAttribute($value): void
    {
        $this->attributes['cpf'] = Cpf::normalize($value);
    }

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function grupos()
    {
        return $this->belongsToMany(Grupo::class);
    }

    public function grupoIds(): array
    {
        return $this->grupos()->pluck('grupos.id')->map(fn ($id) => (int) $id)->toArray();
    }

    public function gruposLiderados()
    {
        return $this->hasMany(Grupo::class, 'lider_id');
    }

    /** Grupos que a pessoa lidera, mais os subgrupos deles (quem lidera o pai gerencia os filhos). */
    public function grupoIdsLiderados(): array
    {
        $proprios = $this->gruposLiderados()->pluck('id');

        return $proprios
            ->merge(Grupo::whereIn('grupo_pai_id', $proprios)->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->toArray();
    }

    public function escalas()
    {
        return $this->belongsToMany(Escala::class, 'escala_membros')
            ->withPivot('id', 'status', 'funcao', 'confirmado_em')
            ->withTimestamps();
    }

    public function escalasLideradas()
    {
        return $this->hasMany(Escala::class, 'created_by');
    }

    public function convidadoPor()
    {
        return $this->belongsTo(self::class, 'convidado_por_id');
    }

    public function convidados()
    {
        return $this->hasMany(self::class, 'convidado_por_id');
    }

    public function familia()
    {
        return $this->belongsTo(Familia::class);
    }

    public function deviceTokens()
    {
        return $this->hasMany(DeviceToken::class);
    }

    public function routeNotificationForFcm(): array
    {
        return $this->deviceTokens()->pluck('token')->all();
    }

    public function scopeMembros($q)
    {
        return $q->where('tipo', 'membro');
    }

    public function scopeVisitantes($q)
    {
        return $q->where('tipo', 'visitante');
    }

    public function isPastor()
    {
        return $this->role?->name === 'pastor';
    }

    /** Pode escrever pregações (roteiro no iPad do púlpito). `is_pregador` fica fora do $fillable: só o pastor marca. */
    public function podePregar(): bool
    {
        return $this->isPastor() || (bool) $this->is_pregador;
    }

    public function isLider()
    {
        return $this->role?->name === 'lider';
    }

    public function isMembro()
    {
        return $this->role?->name === 'membro';
    }

    public function isVisitante(): bool
    {
        return $this->tipo === 'visitante';
    }

    public function isResponsavelFamilia(): bool
    {
        return $this->familia?->responsavel_id === $this->id;
    }

    public function canManageGrupo(int $grupoId): bool
    {
        return $this->isPastor() || in_array($grupoId, $this->grupoIdsLiderados());
    }
}
