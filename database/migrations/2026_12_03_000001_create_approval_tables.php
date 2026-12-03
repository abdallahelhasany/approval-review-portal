<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_types', function (Blueprint $table) {
            $table->id();
            $table->string('key', 40)->unique();
            $table->string('name');
            $table->string('prefix', 6)->unique();
            $table->string('description')->nullable();
            $table->json('fields');
            $table->unsignedSmallInteger('sla_hours')->default(48);
            $table->timestamps();
        });

        Schema::create('approval_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('request_type_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->foreignId('approver_id')->constrained('users');
            $table->timestamps();
            $table->unique(['request_type_id', 'position']);
        });

        Schema::create('delegations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegator_id')->constrained('users');
            $table->foreignId('delegate_id')->constrained('users');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['delegator_id', 'revoked_at']);
            $table->index(['delegate_id', 'revoked_at']);
        });

        Schema::create('approval_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->nullable()->unique();
            $table->foreignId('request_type_id')->constrained();
            $table->foreignId('submitter_id')->constrained('users');
            $table->string('title');
            $table->string('status', 24)->index();
            $table->unsignedInteger('current_version')->default(1);
            $table->unsignedSmallInteger('current_position')->nullable();
            $table->timestamp('waiting_since')->nullable();
            $table->timestamp('overdue_flagged_at')->nullable();
            $table->timestamp('submitted_at');
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'waiting_since']);
        });

        Schema::create('request_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('title');
            $table->json('data');
            $table->text('note')->nullable();
            $table->json('changes')->nullable();
            $table->foreignId('created_by')->constrained('users');
            $table->timestamp('created_at');
            $table->unique(['approval_request_id', 'number']);
        });

        Schema::create('request_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedSmallInteger('position');
            $table->string('name');
            $table->foreignId('approver_id')->constrained('users');
            $table->string('status', 24);
            $table->foreignId('acted_by_id')->nullable()->constrained('users');
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users');
            $table->timestamp('acted_at')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['approval_request_id', 'version', 'position']);
            $table->index(['approver_id', 'status']);
        });

        Schema::create('request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('action', 32);
            $table->unsignedSmallInteger('step_position')->nullable();
            $table->foreignId('on_behalf_of_id')->nullable()->constrained('users');
            $table->text('comment')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('created_at');
            $table->index(['approval_request_id', 'created_at']);
        });

        Schema::create('notices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('approval_request_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('kind', 32);
            $table->string('message');
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at');
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        foreach (['notices', 'request_events', 'request_steps', 'request_versions', 'approval_requests', 'delegations', 'approval_steps', 'request_types'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
