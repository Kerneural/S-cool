<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->json('simulated_viewer_config')->nullable()->after('webinar_video_url');
            $table->json('simulated_chat_script')->nullable()->after('simulated_viewer_config');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['simulated_viewer_config', 'simulated_chat_script']);
        });
    }
};
