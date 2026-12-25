<?php

use App\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('category', 20)->nullable();
            $table->smallInteger('reminded')->nullable()->comment('The last reminder sent, in days before the warranty ends');
        });

        // The web page shows one person's receipts. Until now, the first to link was the owner.
        $first = DB::table('users')->where('allowed', true)->min('id');
        if ($first !== null) {
            app(Settings::class)->set('owner_id', (string) $first);
        }
    }

    public function down(): void
    {
        Schema::table('receipts', fn (Blueprint $table) => $table->dropColumn(['category', 'reminded']));
        DB::table('settings')->where('name', 'owner_id')->delete();
    }
};
