<?php

namespace TapanDerasari\MysqlEncrypt\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Remembers table columns for the current request or queued job, so that
 * "select *" queries don't each trigger a schema lookup.
 */
class ColumnListing
{
    /**
     * @var array<string, array<int, string>>
     */
    protected array $columns = [];

    protected bool $enabled = true;

    /**
     * @param string $table
     * @return array<int, string>
     */
    public function get(string $table): array
    {
        // The database name keeps tenants that share a connection name apart.
        $key = implode('|', [DB::getDefaultConnection(), DB::getDatabaseName(), DB::getTablePrefix(), $table]);

        if ($this->enabled && isset($this->columns[$key])) {
            return $this->columns[$key];
        }

        $columns = Schema::getColumnListing($table);

        // An empty list means the table was not found, so look again next time.
        if ($this->enabled && $columns !== []) {
            $this->columns[$key] = $columns;
        }

        return $columns;
    }

    /**
     * Forget all remembered columns, e.g. after changing a table outside a migration.
     */
    public function flush(): void
    {
        $this->columns = [];
    }

    /**
     * Always look columns up, because migrations may change them between reads.
     */
    public function disable(): void
    {
        $this->flush();
        $this->enabled = false;
    }

    public function enable(): void
    {
        $this->flush();
        $this->enabled = true;
    }
}
