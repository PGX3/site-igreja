<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            // Subgrupo: um grupo normal que pertence a outro (ex.: "Louvor Sábado" dentro de "Louvor")
            $table->foreignId('grupo_pai_id')->nullable()->after('lider_id')->constrained('grupos')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('grupos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('grupo_pai_id');
        });
    }
};
