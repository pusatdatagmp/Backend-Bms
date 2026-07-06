<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('template_surat', function (Blueprint $table) {
            $table->id();

            $table->string('nama_template');

            $table->enum('jenis_dokumen', [
                'invoice',
                'surat_jalan',
                'tanda_terima',
            ]);

            $table->boolean('is_default')->default(false);

            $table->longText('html_template');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('template_surat');
    }
};
