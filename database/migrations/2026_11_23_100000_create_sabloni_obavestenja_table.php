<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Шаблони мејла којим се корисници радног места обавештавају о уоченој грешци у
     * подацима (пре или после исправке). Текст пишу колеге са дозволом
     * ObavestenjaOIspravkama; одговори корисника стижу на адресу из шаблона.
     */
    public function up(): void
    {
        Schema::create('sabloni_obavestenja', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->string('naslov');
            $table->text('tekst');
            $table->string('odgovor_na');
            $table->timestamps();

            $table->engine = 'InnoDB';
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sabloni_obavestenja');
    }
};
