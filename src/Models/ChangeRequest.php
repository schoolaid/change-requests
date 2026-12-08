<?php

namespace Said\ChangeRequests\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Said\ChangeRequests\Casts\SafeEnum;
use Said\ChangeRequests\Enums\ChangeRequestOrigin;
use Said\ChangeRequests\Enums\ChangeRequestPriority;
use Said\ChangeRequests\Enums\ChangeRequestStatus;
use Said\ChangeRequests\Enums\MessageRole;

/**
 * @property int $id
 * @property string $uuid
 * @property string $title
 * @property string $description
 * @property string|null $category
 * @property ChangeRequestPriority|null $priority Null si la BD trae un valor fuera del enum (ver SafeEnum)
 * @property ChangeRequestStatus|null $status Null si la BD trae un valor fuera del enum (ver SafeEnum)
 * @property string $created_by_id
 * @property string $created_by_name
 * @property string $created_by_email
 * @property string|null $school_id
 * @property string|null $school_name
 * @property string $source_app
 * @property MessageRole|null $last_actor Null si la BD trae un valor fuera del enum (ver SafeEnum)
 * @property array<int, array<string, mixed>> $messages Cada mensaje puede traer `attachments` (paths) desde 0.6.0
 * @property array<string, string>|null $metadata
 * @property array<int, string>|null $images
 * @property ChangeRequestOrigin|null $origin_type Null si la columna no existe aún o trae un valor fuera del enum
 * @property string|null $origin_id
 * @property \Illuminate\Support\Carbon|null $closed_at
 */
class ChangeRequest extends Model
{
    use SoftDeletes;

    protected $table = 'change_requests';

    protected $fillable = [
        'uuid',
        'title',
        'description',
        'category',
        'priority',
        'status',
        'created_by_id',
        'created_by_name',
        'created_by_email',
        'school_id',
        'school_name',
        'source_app',
        'last_actor',
        'messages',
        'metadata',
        'images',
        'origin_type',
        'origin_id',
        'closed_at',
    ];

    /**
     * Se resuelve en runtime (no con $connection) para que los tests puedan
     * apuntar el paquete a SQLite sin tocar la BD compartida.
     */
    public function getConnectionName(): ?string
    {
        return config('change-requests.connection');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SafeEnum::class . ':' . ChangeRequestStatus::class,
            'priority' => SafeEnum::class . ':' . ChangeRequestPriority::class,
            'last_actor' => SafeEnum::class . ':' . MessageRole::class,
            'messages' => 'array',
            'metadata' => 'array',
            'images' => 'array',
            'origin_type' => SafeEnum::class . ':' . ChangeRequestOrigin::class,
            'closed_at' => 'datetime',
        ];
    }

    /**
     * La tabla es compartida entre apps con distinto `app.timezone`: todas escriben y leen
     * sus fechas en esta zona.
     */
    public static function canonicalTimezone(): string
    {
        return (string) config('change-requests.timezone', 'America/Guatemala');
    }

    public function freshTimestamp(): CarbonInterface
    {
        return Date::now(static::canonicalTimezone());
    }

    /**
     * Guarda la hora de pared de la zona canónica: un Carbon en otra zona se convierte al
     * mismo instante antes de formatearse.
     */
    public function fromDateTime($value): mixed
    {
        if (empty($value)) {
            return $value;
        }

        return $this->asDateTime($value)
            ->copy()
            ->setTimezone(static::canonicalTimezone())
            ->format($this->getDateFormat());
    }

    /**
     * Solo un string crudo (el de la BD) se interpreta en la zona canónica; un Carbon o
     * DateTime ya trae su zona y un timestamp numérico es un instante, así que van al padre.
     */
    protected function asDateTime($value): CarbonInterface
    {
        if (! is_string($value) || is_numeric($value)) {
            return parent::asDateTime($value);
        }

        $timezone = static::canonicalTimezone();

        if ($this->isStandardDateFormat($value)) {
            return Date::createFromFormat('Y-m-d', $value, $timezone)->startOfDay();
        }

        try {
            $date = Date::createFromFormat($this->getDateFormat(), $value, $timezone);
        } catch (InvalidArgumentException) {
            $date = false;
        }

        return $date ?: Date::parse($value, $timezone);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            if (empty($model->uuid)) {
                $model->uuid = (string) Str::uuid();
            }

            if ($model->messages === null) {
                $model->messages = [];
            }
        });
    }
}
