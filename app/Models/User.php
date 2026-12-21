<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Area;
use App\Support\Auditoria\DatoReservado;
use App\Support\Auditoria\EventoAuditoria;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property bool $activo
 * @property int|null $empresa_id
 */
class User extends Authenticatable implements Auditable // , MustVerifyEmail
{
    public const MENSAJE_INACTIVO = 'Su usuario está inactivo. Comuníquese con el administrador.';

    use AuditableTrait;

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    use HasRoles;

    /**
     * Atributos que nunca se copian a la tabla auditoria.
     *
     * @var list<string>
     */
    protected $auditExclude = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * Nace activo. "activo" no es asignable en bloque: lo cambia la Acción CambiarEstadoUsuario.
     *
     * @var array<string, mixed>
     */
    protected $attributes = ['activo' => true];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /** Evento de auditoría de un cambio de contraseña. */
    public const EVENTO_CONTRASENA = 'contrasena_cambiada';

    /**
     * La contraseña no se copia a la auditoría ($auditExclude), pero su cambio sí queda: quién, a quién y cuándo,
     * sin el valor (CLAUDE.md §2.5). Cubre al Super admin, Ajustes → Contraseña y «¿Olvidó su contraseña?».
     */
    protected static function booted(): void
    {
        static::updated(function (User $usuario) {
            if ($usuario->wasChanged('password')) {
                EventoAuditoria::registrar($usuario, self::EVENTO_CONTRASENA, ['contraseña' => DatoReservado::TEXTO], ['contraseña' => DatoReservado::TEXTO]);
            }
        });
    }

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
            'activo' => 'boolean',
        ];
    }

    /**
     * Empresa del usuario del portal (solo rol Empresa).
     *
     * @return BelongsTo<Empresa, $this>
     */
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    /**
     * Datos profesionales (registro, especialidad y firma) si diligencia historias clínicas.
     *
     * @return HasOne<Profesional, $this>
     */
    public function profesional(): HasOne
    {
        return $this->hasOne(Profesional::class, 'usuario_id');
    }

    /** @param  Builder<self>  $query */
    public function scopeActivos(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Un usuario inactivo no recibe enlaces para restablecer la contraseña: no podría entrar igual.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        if ($this->activo) {
            parent::sendPasswordResetNotification($token);
        }
    }

    /**
     * Área de la aplicación a la que entra el usuario según sus permisos, o null si no tiene ninguna.
     */
    public function area(): ?Area
    {
        return Area::paraUsuario($this);
    }

    /**
     * Nombre de la ruta de inicio del usuario; sin área, sus ajustes de cuenta.
     */
    public function rutaDeInicio(): string
    {
        return $this->area()?->rutaInicio() ?? 'settings.profile';
    }

    /**
     * Iniciales del avatar: la primera y la última palabra del nombre, para que quepan en el recuadro
     * («Super admin de prueba» → «SP»).
     */
    public function initials(): string
    {
        $palabras = array_values(array_filter(preg_split('/\s+/u', trim($this->name)) ?: []));

        if ($palabras === []) {
            return '';
        }

        $primera = $palabras[0];
        $ultima = count($palabras) > 1 ? $palabras[count($palabras) - 1] : null;

        return Str::upper(Str::substr($primera, 0, 1).($ultima === null ? '' : Str::substr($ultima, 0, 1)));
    }
}
