<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateMobileSsoSessions extends Migration
{
    public function up()
    {
        Schema::create('mobile_sso_challenges', function (Blueprint $table) {
            $table->string('nonce_hash', 64)->primary();
            $table->timestamp('expires_at')->index();
        });
        Schema::create('mobile_sso_sessions', function (Blueprint $table) {
            $table->string('token_hash', 64)->primary();
            $table->string('issuer', 255)->charset('ascii')->collation('ascii_bin');
            $table->string('subject', 255)->charset('ascii')->collation('ascii_bin');
            $table->string('email', 255);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('expires_at')->index();
        });
    }

    public function down()
    {
        Schema::dropIfExists('mobile_sso_sessions');
        Schema::dropIfExists('mobile_sso_challenges');
    }
}
