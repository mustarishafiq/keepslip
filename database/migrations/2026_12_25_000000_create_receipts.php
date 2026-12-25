<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->bigInteger('telegram_id')->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('status', 10)->default('reading');
            $table->string('photo_path');
            $table->char('photo_hash', 64);
            $table->string('item')->nullable();
            $table->string('shop')->nullable();
            $table->string('company')->nullable();
            $table->char('currency', 3)->nullable();
            $table->bigInteger('total')->nullable()->comment('In the smallest unit of the currency');
            $table->date('bought_on')->nullable();
            $table->string('date_printed')->nullable();
            $table->char('country', 2)->nullable();
            $table->json('date_options')->nullable()->comment('Dates to choose from when the printed one is unclear');
            $table->date('cover_ends_on')->nullable();
            $table->json('flags')->nullable();
            $table->json('raw')->nullable()->comment('What the model answered');
            $table->decimal('read_cost', 10, 6)->default(0)->comment('US dollars');
            $table->bigInteger('photo_message_id')->nullable();
            $table->bigInteger('card_message_id')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'photo_hash']);
            $table->index(['user_id', 'status', 'bought_on']);
        });

        // The question the bot is waiting for a typed answer to.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('asking_receipt_id')->nullable()->constrained('receipts')->nullOnDelete();
            $table->string('asking_field', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('asking_receipt_id'));
        Schema::dropIfExists('receipts');
        Schema::dropIfExists('users');
    }
};
