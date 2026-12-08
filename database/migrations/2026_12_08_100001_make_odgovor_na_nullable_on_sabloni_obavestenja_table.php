<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Опште обавештење је аутоматска порука без адресе за одговор — адреса остаје само
     * код шаблона уз радно место (сагласност на исправку стиже одговором на мејл).
     */
    public function up(): void
    {
        Schema::table('sabloni_obavestenja', function (Blueprint $table) {
            $table->string('odgovor_na')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('sabloni_obavestenja', function (Blueprint $table) {
            $table->string('odgovor_na')->nullable(false)->change();
        });
    }
};
