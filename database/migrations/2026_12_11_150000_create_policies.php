<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The policy library: written by Human Resources and Management, read and
     * acknowledged by everyone.
     */
    public function up(): void
    {
        Schema::create('policies', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->string('reference')->nullable();
            $table->string('category', 60)->default('General');
            $table->longText('body');
            $table->string('status', 20)->default('Draft');
            $table->foreignId('created_by')->nullable();
            $table->foreignId('updated_by')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->foreign('created_by', 'fk_policy_author')->references('id')->on('users')->nullOnDelete();
            $table->foreign('updated_by', 'fk_policy_editor')->references('id')->on('users')->nullOnDelete();
            $table->index(['status', 'category']);
        });

        Schema::create('policy_acknowledgements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('policy_id');
            $table->foreignId('user_id');
            $table->timestamp('acknowledged_at');
            $table->timestamps();

            $table->unique(['policy_id', 'user_id'], 'uq_policy_ack');
            $table->foreign('policy_id', 'fk_ack_policy')->references('id')->on('policies')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_ack_user')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('policy_acknowledgements');
        Schema::dropIfExists('policies');
    }
};
