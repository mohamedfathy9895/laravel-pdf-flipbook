<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flipbook_publications', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('direction', 3)->default('ltr');
            // The version readers see. No foreign key: the two tables would
            // depend on each other.
            $table->unsignedBigInteger('current_version_id')->nullable();
            $table->timestamps();
        });

        Schema::create('flipbook_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status', 20)->default('pending')->index();
            $table->string('disk');
            $table->string('original_path');
            $table->unsignedBigInteger('original_bytes');
            $table->string('web_path')->nullable();
            $table->unsignedBigInteger('web_bytes')->nullable();
            $table->string('cover_path')->nullable();
            $table->unsignedInteger('page_count')->nullable();
            $table->timestamps();
            $table->unique(['publication_id', 'number']);
        });

        Schema::create('flipbook_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('flipbook_versions')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->float('width', precision: 53);
            $table->float('height', precision: 53);
            $table->string('quality', 20);
            $table->longText('text');
            $table->json('lines');
            $table->unique(['version_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flipbook_pages');
        Schema::dropIfExists('flipbook_versions');
        Schema::dropIfExists('flipbook_publications');
    }
};
