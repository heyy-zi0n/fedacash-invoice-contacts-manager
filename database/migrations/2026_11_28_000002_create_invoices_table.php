<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')
                ->constrained('contacts')
                ->restrictOnDelete()
                ->cascadeOnUpdate();
            $table->decimal('amount', 12, 2);
            $table->date('due_date');
            $table->text('description');
            $table->enum('status', ['draft', 'sent', 'paid'])->default('draft');
            $table->timestamps();

            $table->index('contact_id', 'idx_invoices_contact_id');
            $table->index('status', 'idx_invoices_status');
            $table->index('due_date', 'idx_invoices_due_date');
        });

        if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            DB::statement(
                'ALTER TABLE invoices ADD CONSTRAINT chk_invoices_amount_positive CHECK (amount > 0)'
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
