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
        Schema::create('booklet_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('program_id')->nullable()->constrained('programs')->nullOnDelete();
            $table->string('name');
            $table->string('badge_code', 16);
            $table->string('accent_color', 16)->default('#7C2456');
            $table->string('paper_size', 32)->default('a4_landscape');
            $table->string('header_title')->nullable();
            $table->string('affiliation_text')->nullable();
            $table->string('address_text')->nullable();
            $table->string('secondary_logo_path')->nullable();
            $table->string('back_crest_path')->nullable();
            $table->string('watermark_text')->nullable();
            $table->json('instructions')->nullable();
            $table->unsignedTinyInteger('examiner_rows')->default(24);
            $table->unsignedTinyInteger('question_boxes')->default(12);
            $table->string('department_field_source', 24)->default('program');
            $table->boolean('show_candidate_name')->default(false);
            $table->string('serial_prefix', 32)->nullable();
            $table->unsignedTinyInteger('serial_padding')->default(5);
            $table->unsignedBigInteger('next_serial_number')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['institution_id', 'program_id']);
        });

        Schema::create('booklet_batches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('booklet_template_id')->constrained('booklet_templates')->cascadeOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->unsignedTinyInteger('min_payment_percentage')->nullable();
            $table->string('title');
            $table->string('source_type', 24)->default('system');
            $table->string('exam_code', 64)->nullable();
            $table->string('paper', 64)->nullable();
            $table->string('level_set', 64)->nullable();
            $table->string('exam_date', 64)->nullable();
            $table->string('exam_time', 64)->nullable();
            $table->unsignedBigInteger('start_serial');
            $table->unsignedBigInteger('end_serial');
            $table->unsignedInteger('total_booklets');
            $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'academic_session_id']);
        });

        Schema::create('booklet_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booklet_batch_id')->constrained('booklet_batches')->cascadeOnDelete();
            $table->foreignId('booklet_template_id')->constrained('booklet_templates')->cascadeOnDelete();
            $table->foreignId('institution_id')->constrained('institutions')->cascadeOnDelete();
            $table->foreignId('student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('academic_session_id')->nullable()->constrained('academic_sessions')->nullOnDelete();
            $table->foreignId('semester_id')->nullable()->constrained('semesters')->nullOnDelete();
            $table->foreignId('course_id')->nullable()->constrained('courses')->nullOnDelete();
            $table->unsignedBigInteger('serial_sequence');
            $table->string('serial_number', 64);
            $table->string('admission_number', 64)->nullable();
            $table->string('candidate_name')->nullable();
            $table->string('department_name')->nullable();
            $table->string('exam_code', 64)->nullable();
            $table->string('paper', 64)->nullable();
            $table->string('level_set', 64)->nullable();
            $table->string('course_title')->nullable();
            $table->string('exam_date', 64)->nullable();
            $table->string('exam_time', 64)->nullable();
            $table->decimal('payment_percentage', 5, 2)->nullable();
            $table->string('status', 24)->default('generated');
            $table->string('void_reason')->nullable();
            $table->foreignId('voided_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->timestamp('printed_at')->nullable();
            $table->unsignedInteger('reprint_count')->default(0);
            $table->timestamps();

            $table->unique(['booklet_template_id', 'serial_number'], 'booklet_items_tpl_serial_unique');
            $table->index(['institution_id', 'status']);
            $table->index(['student_id', 'course_id', 'academic_session_id', 'semester_id'], 'booklet_items_student_course_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('booklet_items');
        Schema::dropIfExists('booklet_batches');
        Schema::dropIfExists('booklet_templates');
    }
};
