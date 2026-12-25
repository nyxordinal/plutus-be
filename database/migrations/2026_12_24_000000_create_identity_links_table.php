<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateIdentityLinksTable extends Migration
{
    public function up()
    {
        Schema::create('identity_links', function (Blueprint $table) {
            $table->string('issuer', 255)->charset('ascii')->collation('ascii_bin');
            $table->string('subject', 255)->charset('ascii')->collation('ascii_bin');
            $table->unsignedBigInteger('user_id');
            $table->primary(['issuer', 'subject']);
            $table->unique(['issuer', 'user_id']);
            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
        });
    }

    public function down()
    {
        Schema::dropIfExists('identity_links');
    }
}
