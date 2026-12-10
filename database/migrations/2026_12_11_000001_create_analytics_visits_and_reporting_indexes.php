<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('analytics_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('community_id')->nullable()->constrained('communities')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path', 255);
            $table->string('referrer_type', 24)->default('direct');
            $table->string('referrer_host', 191)->nullable();
            $table->timestamp('visited_at');

            $table->index(['community_id', 'visited_at'], 'analytics_visits_comm_visited_idx');
            $table->index(['visited_at', 'referrer_type', 'referrer_host'], 'analytics_visits_visited_ref_idx');
            $table->index(['community_id', 'referrer_type', 'referrer_host', 'visited_at'], 'analytics_visits_comm_ref_visited_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->index(['community_id', 'status', 'paid_at'], 'payments_comm_status_paid_idx');
            $table->index(['status', 'paid_at'], 'payments_status_paid_idx');
            $table->index(['community_id', 'status', 'created_at'], 'payments_comm_status_created_idx');
            $table->index(['status', 'created_at'], 'payments_status_created_idx');
        });

        Schema::table('community_memberships', function (Blueprint $table) {
            $table->index(['community_id', 'status', 'created_at'], 'memberships_comm_status_created_idx');
            $table->index(['status', 'created_at'], 'memberships_status_created_idx');
        });

        Schema::table('course_entitlements', function (Blueprint $table) {
            $table->index(['community_id', 'created_at'], 'entitlements_comm_created_idx');
            $table->index(['created_at'], 'entitlements_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('course_entitlements', function (Blueprint $table) {
            $table->dropIndex('entitlements_comm_created_idx');
            $table->dropIndex('entitlements_created_idx');
        });

        Schema::table('community_memberships', function (Blueprint $table) {
            $table->dropIndex('memberships_comm_status_created_idx');
            $table->dropIndex('memberships_status_created_idx');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_comm_status_paid_idx');
            $table->dropIndex('payments_status_paid_idx');
            $table->dropIndex('payments_comm_status_created_idx');
            $table->dropIndex('payments_status_created_idx');
        });

        Schema::dropIfExists('analytics_visits');
    }
};
