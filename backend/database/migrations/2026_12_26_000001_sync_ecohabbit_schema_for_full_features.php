<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rewards', function (Blueprint $table) {
            if (! Schema::hasColumn('rewards', 'terms')) {
                $table->text('terms')->nullable()->after('description');
            }
            if (! Schema::hasColumn('rewards', 'partner')) {
                $table->string('partner')->default('EcoHabbit')->after('terms');
            }
            if (! Schema::hasColumn('rewards', 'reward_category')) {
                $table->string('reward_category', 32)->nullable()->after('type');
            }
            if (! Schema::hasColumn('rewards', 'valid_until')) {
                $table->date('valid_until')->nullable()->after('stock');
            }
        });

        Schema::table('events', function (Blueprint $table) {
            if (! Schema::hasColumn('events', 'ends_at')) {
                $table->dateTime('ends_at')->nullable()->after('event_date');
            }
            if (! Schema::hasColumn('events', 'moderation_status')) {
                $table->string('moderation_status', 20)->default('pending')->after('status');
            }
            if (! Schema::hasColumn('events', 'review_note')) {
                $table->text('review_note')->nullable()->after('moderation_status');
            }
            if (! Schema::hasColumn('events', 'poster_key')) {
                $table->string('poster_key')->nullable()->after('review_note');
            }
            if (! Schema::hasColumn('events', 'reviewed_by')) {
                $table->foreignId('reviewed_by')->nullable()->after('poster_key')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('events', 'reviewed_at')) {
                $table->dateTime('reviewed_at')->nullable()->after('reviewed_by');
            }
            $table->index(['moderation_status', 'event_date'], 'events_mod_status_date_idx');
        });

        Schema::table('waste_submissions', function (Blueprint $table) {
            if (! Schema::hasColumn('waste_submissions', 'rejection_reason')) {
                $table->text('rejection_reason')->nullable()->after('status');
            }
            $table->index(['status', 'confirmed_at'], 'waste_sub_status_confirmed_idx');
            $table->index(['user_id', 'challenge_id', 'submitted_at'], 'waste_sub_user_chal_submitted_idx');
        });

        // Add dedicated FK-leading indexes before dropping the composite unique key so MySQL keeps FK index coverage.
        Schema::table('user_challenges', function (Blueprint $table) {
            $table->index(['user_id', 'status', 'completed_at'], 'uc_user_status_completed_idx');
            $table->index(['challenge_id', 'status'], 'uc_challenge_status_idx');
            $table->index(['status', 'completed_at'], 'uc_status_completed_idx');
        });

        Schema::table('user_challenges', function (Blueprint $table) {
            $table->dropUnique('user_challenges_user_id_challenge_id_unique');
        });

        Schema::table('streaks', function (Blueprint $table) {
            $table->index(['last_activity_date'], 'streaks_last_activity_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->index(['role', 'is_active', 'total_xp'], 'users_role_active_xp_idx');
        });

        Schema::table('waste_detections', function (Blueprint $table) {
            $table->index(['waste_class'], 'waste_detections_class_idx');
        });

        Schema::table('redemptions', function (Blueprint $table) {
            $table->index(['status'], 'redemptions_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('redemptions', function (Blueprint $table) {
            $table->dropIndex('redemptions_status_idx');
        });

        Schema::table('waste_detections', function (Blueprint $table) {
            $table->dropIndex('waste_detections_class_idx');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex('users_role_active_xp_idx');
        });

        Schema::table('streaks', function (Blueprint $table) {
            $table->dropIndex('streaks_last_activity_idx');
        });

        Schema::table('user_challenges', function (Blueprint $table) {
            $table->unique(['user_id', 'challenge_id']);
            $table->dropIndex('uc_user_status_completed_idx');
            $table->dropIndex('uc_challenge_status_idx');
            $table->dropIndex('uc_status_completed_idx');
        });

        Schema::table('waste_submissions', function (Blueprint $table) {
            $table->dropIndex('waste_sub_status_confirmed_idx');
            $table->dropIndex('waste_sub_user_chal_submitted_idx');
            if (Schema::hasColumn('waste_submissions', 'rejection_reason')) {
                $table->dropColumn('rejection_reason');
            }
        });

        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex('events_mod_status_date_idx');
            if (Schema::hasColumn('events', 'reviewed_by')) {
                $table->dropConstrainedForeignId('reviewed_by');
            }
            $cols = array_filter(
                ['ends_at', 'moderation_status', 'review_note', 'poster_key', 'reviewed_at'],
                fn (string $col) => Schema::hasColumn('events', $col)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('rewards', function (Blueprint $table) {
            $cols = array_filter(
                ['terms', 'partner', 'reward_category', 'valid_until'],
                fn (string $col) => Schema::hasColumn('rewards', $col)
            );
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
