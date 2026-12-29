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
            // "draft", "published" or "private". Published with a date in the
            // future means scheduled. The date is in Unix seconds.
            $table->string('state', 20)->default('draft');
            $table->unsignedBigInteger('published_at')->nullable();
            $table->string('password_hash')->nullable();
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
            $table->string('share_path')->nullable();
            // The first pages alone, for readers who have not sent the form yet.
            $table->string('preview_path')->nullable();
            $table->unsignedInteger('preview_pages')->nullable();
            $table->unsignedBigInteger('preview_bytes')->nullable();
            $table->unsignedInteger('preview_tried')->nullable();
            $table->unsignedTinyInteger('preview_tries')->default(0);
            $table->unsignedInteger('page_count')->nullable();
            $table->string('text_source', 10)->nullable();
            $table->string('compression', 20)->nullable();
            // Processing: the step to run next, or the one that failed. Null
            // when none is left.
            $table->string('step', 20)->nullable()->default('check');
            $table->unsignedTinyInteger('progress')->default(0);
            $table->unsignedInteger('attempts')->default(0);
            // Whoever holds the claim works on the version. Times are Unix
            // seconds, so that daylight saving cannot move them.
            $table->string('claim', 32)->nullable();
            $table->unsignedBigInteger('claimed_until')->nullable();
            $table->string('error_code', 60)->nullable();
            $table->json('error_details')->nullable();
            $table->text('error_log')->nullable();
            // When readers first got this PDF, in Unix seconds.
            $table->unsignedBigInteger('online_at')->nullable();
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
            // Without accents, capitals and signs: see FlipbookKit\Extraction\PlainText.
            $table->longText('search');
            $table->json('lines');
            $table->unique(['version_id', 'number']);
        });

        Schema::create('flipbook_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->string('slug');
            $table->string('title');
            $table->string('section')->nullable();
            $table->string('author')->nullable();
            // Written by the publisher, never taken from the PDF.
            $table->text('excerpt')->nullable();
            $table->unsignedInteger('first_page');
            $table->unsignedInteger('last_page');
            // The PDF that the page numbers belong to, and what they are in others.
            $table->unsignedBigInteger('version_id')->nullable();
            $table->json('places')->nullable();
            $table->string('image_disk')->nullable();
            $table->string('image_path')->nullable();
            // The page that it shows, when it was drawn from one.
            $table->unsignedInteger('image_page')->nullable();
            $table->string('share_path')->nullable();
            $table->timestamps();
            $table->unique(['publication_id', 'slug']);
        });

        // Videos on the pages. Places are shares of the page, from its top left corner.
        Schema::create('flipbook_hotspots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('flipbook_versions')->cascadeOnDelete();
            $table->unsignedInteger('page');
            foreach (['x', 'y', 'width', 'height'] as $name) {
                $table->float($name, precision: 53);
            }
            $table->string('title');
            // "youtube", "vimeo" or "file", and the code there or the path on the disk.
            $table->string('provider', 10);
            $table->string('video')->nullable();
            $table->string('disk')->nullable();
            $table->timestamps();
        });

        // Names that publications and articles had, which still lead to them.
        Schema::create('flipbook_redirects', function (Blueprint $table) {
            $table->id();
            // 0 for publications, or the publication of an article.
            $table->unsignedBigInteger('scope');
            $table->string('slug');
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained('flipbook_articles')->cascadeOnDelete();
            $table->unique(['scope', 'slug']);
        });

        // Words that readers shared: the numbers of the first and last one on their page.
        Schema::create('flipbook_quotes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->foreignId('article_id')->nullable()->constrained('flipbook_articles')->nullOnDelete();
            $table->foreignId('version_id')->nullable()->constrained('flipbook_versions')->nullOnDelete();
            $table->unsignedInteger('page');
            $table->unsignedInteger('first');
            $table->unsignedInteger('last');
            $table->text('text');
            // Where they are in other PDFs of the publication.
            $table->json('places')->nullable();
            $table->timestamps();
            $table->unique(['version_id', 'page', 'first', 'last']);
        });

        // Short addresses. "target" is "all", "a5" for an article, "p7" for a page, "a5/p7", or "q3" for a quote.
        Schema::create('flipbook_short_links', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('target', 60);
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            // Links to an article that was deleted lead to its publication.
            $table->foreignId('article_id')->nullable()->constrained('flipbook_articles')->nullOnDelete();
            $table->unsignedInteger('page')->nullable();
            $table->foreignId('quote_id')->nullable()->constrained('flipbook_quotes')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['publication_id', 'target']);
        });

        // The questions to readers of a publication: see docs/leads.md.
        Schema::create('flipbook_lead_forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->unique()->constrained('flipbook_publications')->cascadeOnDelete();
            $table->boolean('active');
            $table->string('place', 10);
            $table->unsignedInteger('free_pages');
            $table->boolean('required');
            $table->string('title')->nullable();
            $table->text('text')->nullable();
            $table->string('button', 100)->nullable();
            $table->json('ask');
            $table->string('question')->nullable();
            $table->text('consent')->nullable();
            $table->boolean('consent_required');
            $table->boolean('tracking');
            $table->string('privacy_url', 1000)->nullable();
            $table->string('mail_to')->nullable();
            $table->string('webhook_url', 1000)->nullable();
            $table->string('webhook_secret', 64)->nullable();
            $table->timestamps();
        });

        Schema::create('flipbook_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->unsignedBigInteger('article_id')->nullable();
            $table->unsignedInteger('page')->nullable();
            $table->string('email');
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->string('phone', 50)->nullable();
            // The texts as they were shown to this reader.
            $table->string('question')->nullable();
            $table->text('answer')->nullable();
            $table->text('consent')->nullable();
            $table->text('tracking')->nullable();
            $table->string('language', 20);
            $table->timestamp('created_at')->nullable();
        });

        // Leads on their way to an email address or a webhook.
        Schema::create('flipbook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('flipbook_leads')->cascadeOnDelete();
            $table->string('destination', 40);
            $table->unsignedTinyInteger('tries')->default(0);
            $table->unsignedBigInteger('next_at')->nullable()->index();
            $table->unsignedBigInteger('done_at')->nullable();
            $table->text('error')->nullable();
        });

        // Who read what, and for how long. Removed after a while: see "statistics" in config/flipbook.php.
        Schema::create('flipbook_visits', function (Blueprint $table) {
            $table->id();
            $table->string('token', 32)->unique();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            // No foreign keys: a visit outlives the PDF and the article.
            $table->unsignedBigInteger('version_id');
            $table->unsignedBigInteger('article_id')->nullable();
            $table->string('day', 10);
            $table->unsignedBigInteger('started_at');
            $table->string('reader', 32);
            // Only for people who may be named.
            $table->string('person')->nullable()->index();
            $table->string('person_name')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable()->index();
            $table->string('referrer', 100)->nullable();
            $table->unsignedInteger('seconds')->default(0);
            $table->unsignedInteger('last_page');
            $table->unsignedInteger('actions')->default(0);
            $table->boolean('totalled')->default(false);
            $table->index(['publication_id', 'day']);
            $table->index(['totalled', 'day']);
        });

        Schema::create('flipbook_page_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('visit_id')->constrained('flipbook_visits')->cascadeOnDelete();
            $table->unsignedInteger('page');
            $table->unsignedInteger('seconds');
            $table->unique(['visit_id', 'page']);
        });

        // Totals of a day in the time zone of the site: see FlipbookKit\Statistics\Totals and Counter.
        Schema::create('flipbook_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained('flipbook_publications')->cascadeOnDelete();
            $table->string('day', 10);
            $table->string('kind', 20);
            // 0 where the PDF does not matter.
            $table->unsignedBigInteger('version_id')->default(0);
            $table->string('name', 100)->default('');
            $table->unsignedBigInteger('count');
            $table->unsignedBigInteger('seconds')->default(0);
            $table->unique(['publication_id', 'day', 'kind', 'version_id', 'name']);
        });

        // When cron and the queue worker last ran, and the lock of the cron command.
        Schema::create('flipbook_tasks', function (Blueprint $table) {
            $table->string('name', 40)->primary();
            $table->unsignedBigInteger('last_run_at')->nullable();
            $table->string('claim', 32)->nullable();
            $table->unsignedBigInteger('claimed_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flipbook_tasks');
        Schema::dropIfExists('flipbook_daily');
        Schema::dropIfExists('flipbook_page_views');
        Schema::dropIfExists('flipbook_visits');
        Schema::dropIfExists('flipbook_deliveries');
        Schema::dropIfExists('flipbook_leads');
        Schema::dropIfExists('flipbook_lead_forms');
        Schema::dropIfExists('flipbook_short_links');
        Schema::dropIfExists('flipbook_quotes');
        Schema::dropIfExists('flipbook_redirects');
        Schema::dropIfExists('flipbook_hotspots');
        Schema::dropIfExists('flipbook_articles');
        Schema::dropIfExists('flipbook_pages');
        Schema::dropIfExists('flipbook_versions');
        Schema::dropIfExists('flipbook_publications');
    }
};
