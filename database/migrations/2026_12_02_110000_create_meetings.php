<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table): void {
            $table->id();
            $table->string('title');
            $table->text('agenda')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('type', 20)->default('Physical'); // Physical | Virtual
            $table->string('location')->nullable();
            $table->string('meeting_link')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable();
            $table->timestamps();

            $table->foreign('created_by', 'fk_meetings_user')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('meeting_attendees', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('meeting_id');
            $table->foreignId('user_id');
            $table->timestamps();

            $table->unique(['meeting_id', 'user_id'], 'uq_meeting_attendee');
            $table->foreign('meeting_id', 'fk_meeting_attendees_meeting')
                ->references('id')->on('meetings')->cascadeOnDelete();
            $table->foreign('user_id', 'fk_meeting_attendees_user')
                ->references('id')->on('users')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_attendees');
        Schema::dropIfExists('meetings');
    }
};
