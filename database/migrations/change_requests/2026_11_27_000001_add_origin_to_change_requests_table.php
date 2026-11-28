<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const INDEX = 'change_requests_origin_index';

    public function getConnection(): ?string
    {
        return config('change-requests.connection');
    }

    /**
     * Aditiva e idempotente: columnas nulables e índice, cada uno guardado por
     * existencia. El código nuevo tolera que esto aún no se haya corrido.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable('change_requests')) {
            return;
        }

        foreach (['origin_type' => 'string', 'origin_id' => 'string'] as $column => $type) {
            if (! $schema->hasColumn('change_requests', $column)) {
                $schema->table('change_requests', function (Blueprint $table) use ($column) {
                    $table->string($column)->nullable();
                });
            }
        }

        if (! $this->hasOriginIndex()) {
            $schema->table('change_requests', function (Blueprint $table) {
                $table->index(['origin_type', 'origin_id'], self::INDEX);
            });
        }
    }

    /**
     * Quita solo lo que esta migración agregó, y solo si existe.
     */
    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable('change_requests')) {
            return;
        }

        if ($this->hasOriginIndex()) {
            $schema->table('change_requests', function (Blueprint $table) {
                $table->dropIndex(self::INDEX);
            });
        }

        $present = array_values(array_filter(
            ['origin_type', 'origin_id'],
            fn (string $column) => $schema->hasColumn('change_requests', $column),
        ));

        if ($present !== []) {
            $schema->table('change_requests', function (Blueprint $table) use ($present) {
                $table->dropColumn($present);
            });
        }
    }

    private function hasOriginIndex(): bool
    {
        $schema = Schema::connection($this->getConnection());

        foreach ($schema->getIndexes('change_requests') as $index) {
            if ($index['name'] === self::INDEX || $index['columns'] === ['origin_type', 'origin_id']) {
                return true;
            }
        }

        return false;
    }
};
