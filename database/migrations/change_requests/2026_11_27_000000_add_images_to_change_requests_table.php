<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('change-requests.connection');
    }

    /**
     * Aditiva e idempotente: donde la tabla ya trae `images` (la migración
     * original la crea) es un no-op.
     */
    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        if (! $schema->hasTable('change_requests') || $schema->hasColumn('change_requests', 'images')) {
            return;
        }

        $schema->table('change_requests', function (Blueprint $table) {
            $table->json('images')->nullable();
        });
    }

    /**
     * No-op a propósito: `images` es parte de la tabla compartida original y
     * quitarla destruiría datos de otras apps.
     */
    public function down(): void
    {
    }
};
