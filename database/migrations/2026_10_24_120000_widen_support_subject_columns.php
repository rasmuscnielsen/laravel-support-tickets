<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('support-tickets.database_connection');
    }

    public function up(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->table('support_tickets', function (Blueprint $table) {
            $table->text('subject')->nullable()->change();
        });

        // Nothing looks messages up by thread key, and a B-tree index would reject long keys.
        $schema->table('support_messages', function (Blueprint $table) {
            $table->dropIndex(['thread_key']);
            $table->text('thread_key')->nullable()->change();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->getConnection());

        $schema->table('support_tickets', function (Blueprint $table) {
            $table->string('subject')->nullable()->change();
        });

        $schema->table('support_messages', function (Blueprint $table) {
            $table->string('thread_key')->nullable()->change();
            $table->index('thread_key');
        });
    }
};
