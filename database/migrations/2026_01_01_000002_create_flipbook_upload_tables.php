<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // No foreign keys to publications and versions: an upload must outlive
        // them, or nobody would know which parts to remove from the disk.
        Schema::create('flipbook_uploads', function (Blueprint $table) {
            $table->id();
            $table->string('token', 40)->unique();
            $table->string('owner');
            // The same for the same file, person and publication.
            $table->string('fingerprint', 40)->index();
            $table->string('title');
            $table->string('direction', 3);
            // Of the new publication.
            $table->string('state', 20)->default('draft');
            $table->unsignedBigInteger('publication_id')->nullable();
            // Set when it is not a PDF, but the video of a hotspot.
            $table->unsignedBigInteger('hotspot_id')->nullable();
            $table->unsignedBigInteger('bytes');
            $table->unsignedBigInteger('part_bytes');
            $table->string('disk');
            // Unix seconds, as in flipbook_versions.
            $table->unsignedBigInteger('expires_at')->index();
            $table->string('claim', 32)->nullable();
            $table->unsignedBigInteger('claimed_until')->nullable();
            // Set when the upload is complete: the new one, or that of the hotspot.
            $table->unsignedBigInteger('version_id')->nullable();
            $table->timestamps();
        });

        Schema::create('flipbook_upload_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('upload_id')->constrained('flipbook_uploads')->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('path');
            $table->unique(['upload_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flipbook_upload_parts');
        Schema::dropIfExists('flipbook_uploads');
    }
};
