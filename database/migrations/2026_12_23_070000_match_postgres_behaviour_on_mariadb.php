<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Compared byte for byte, as PostgreSQL does. Otherwise josé@example.com would match jose@example.com. */
    private const EXACT_COLUMNS = [
        'email', 'email_normalized', 'credential_id', 'idempotency_key', 'provider_subject', 'object_key', 'opaque_id',
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'mariadb') {
            return;
        }

        $columns = DB::select(
            'SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, DATA_TYPE AS data_type,
                    COLUMN_TYPE AS column_type, IS_NULLABLE AS is_nullable
             FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE()',
        );

        foreach ($columns as $column) {
            $null = $column->is_nullable === 'YES' ? 'NULL' : 'NOT NULL';

            // TEXT holds 64 KB here but is unlimited on PostgreSQL.
            if ($column->data_type === 'text') {
                DB::statement("ALTER TABLE `{$column->table_name}` MODIFY `{$column->column_name}` LONGTEXT {$null}");
            }

            if ($column->data_type === 'varchar' && in_array($column->column_name, self::EXACT_COLUMNS, true)) {
                DB::statement("ALTER TABLE `{$column->table_name}` MODIFY `{$column->column_name}` {$column->column_type} CHARACTER SET utf8mb4 COLLATE utf8mb4_bin {$null}");
            }
        }

        // MariaDB has no partial indexes. Unique indexes ignore NULL, so these columns are NULL for rows outside the rule.
        // They are invisible, so SELECT * and therefore the models do not see them.
        DB::statement('ALTER TABLE users
            DROP INDEX users_email_unique,
            DROP INDEX users_email_normalized_unique,
            ADD COLUMN active_email VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin
                GENERATED ALWAYS AS (IF(deleted_at IS NULL, email, NULL)) VIRTUAL INVISIBLE,
            ADD COLUMN active_email_normalized VARCHAR(320) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin
                GENERATED ALWAYS AS (IF(deleted_at IS NULL, email_normalized, NULL)) VIRTUAL INVISIBLE,
            ADD UNIQUE INDEX users_email_unique (active_email),
            ADD UNIQUE INDEX users_email_normalized_unique (active_email_normalized),
            ADD INDEX users_email_index (email),
            ADD INDEX users_email_normalized_index (email_normalized)');

        // The existing (user_id, type) index already covers rows that have a type.
        DB::statement('ALTER TABLE notification_preferences
            ADD COLUMN global_user_id BIGINT UNSIGNED
                GENERATED ALWAYS AS (IF(type IS NULL, user_id, NULL)) VIRTUAL INVISIBLE,
            ADD UNIQUE INDEX notification_preferences_user_global_unique (global_user_id)');

        DB::statement('ALTER TABLE kb_chunks ADD COLUMN embedding VECTOR(768) NULL');
    }
};
