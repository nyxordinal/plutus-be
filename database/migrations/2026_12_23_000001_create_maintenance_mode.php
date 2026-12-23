<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateMaintenanceMode extends Migration
{
    public function up()
    {
        Schema::create('maintenance_mode', function (Blueprint $table) {
            $table->integer('id')->primary();
            $table->boolean('enabled')->default(false);
        });
        DB::table('maintenance_mode')->insert(['id' => 1]);
    }

    public function down()
    {
        Schema::dropIfExists('maintenance_mode');
    }
}
