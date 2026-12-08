<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Врста шаблона: уз радно место (исправка података) или опште обавештење које се
     * шаље групи корисника (нпр. „Истиче рок за попуњавање"). Постојећи шаблони су сви
     * уз радно место.
     */
    public function up(): void
    {
        Schema::table('sabloni_obavestenja', function (Blueprint $table) {
            $table->string('vrsta', 20)->default('radno_mesto')->after('naziv');
        });
    }

    public function down(): void
    {
        Schema::table('sabloni_obavestenja', function (Blueprint $table) {
            $table->dropColumn('vrsta');
        });
    }
};
