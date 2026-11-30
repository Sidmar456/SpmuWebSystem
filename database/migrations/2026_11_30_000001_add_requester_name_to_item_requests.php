<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Walk-in requester without an account: the admin files the request and this holds the person's name.
    public function up(): void
    {
        Schema::table('item_requests', function (Blueprint $table) {
            $table->string('requester_name')->nullable()->after('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('item_requests', function (Blueprint $table) {
            $table->dropColumn('requester_name');
        });
    }
};
