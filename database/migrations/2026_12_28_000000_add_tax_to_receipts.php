<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('receipts', function (Blueprint $table) {
            $table->string('tax_part', 40)->nullable()->comment('A part of the tax pack for the day it was bought, none if not for tax, null if not decided');
            $table->bigInteger('tax_amount')->nullable()->comment('Minor units, in the currency of the tax pack');
        });
    }

    public function down(): void
    {
        Schema::table('receipts', fn (Blueprint $table) => $table->dropColumn(['tax_part', 'tax_amount']));
    }
};
