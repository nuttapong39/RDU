<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A drug a pharmacist looked at when the checker warned about it, and chose to leave as it is ("คงไว้"):
        // the checker does not raise it again. Nothing here changes a drug code set or a KPI figure.
        Schema::create('drug_code_set_checks', function (Blueprint $table) {
            $table->id();
            $table->string('set_key', 50);
            $table->string('code', 20);                     // HOSxP icode
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['set_key', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('drug_code_set_checks');
    }
};
