<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class AddAnnouncements extends Migration
{
    public function up()
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });
        Schema::create('announcements', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->string('en', 500)->default('');
            $table->string('id_text', 500)->default('');
            $table->boolean('published')->default(false);
        });
        DB::table('announcements')->insert(['id' => 1]);
    }

    public function down()
    {
        Schema::dropIfExists('announcements');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('is_admin');
        });
    }
}
