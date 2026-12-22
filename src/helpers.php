<?php

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

if (!function_exists('db_encrypt_column')) {
    /**
     * Make a column name safe to place in raw SQL.
     *
     * Plain names (optionally dotted or already backticked) are returned unchanged.
     * Any other string is quoted as an identifier, so it can never run as SQL.
     * Pass DB::raw() to use an expression on purpose.
     *
     * @param string|\Illuminate\Contracts\Database\Query\Expression $column
     * @return string
     */
    function db_encrypt_column($column)
    {
        if ($column instanceof Expression) {
            return (string) $column->getValue(DB::connection()->getQueryGrammar());
        }

        $segment = '(?:[\p{L}\p{N}_$]+|`(?:[^`]|``)+`)';

        if (preg_match("/\A{$segment}(?:\.{$segment})*\z/u", $column)) {
            return $column;
        }

        return implode('.', array_map(
            fn ($part) => '`' . str_replace('`', '``', $part) . '`',
            explode('.', $column)
        ));
    }
}

if (!function_exists('db_encrypt')) {
    /**
     * Encrypt value.
     *
     * @param mixed $value
     * @return \Illuminate\Database\Query\Expression
     */
    function db_encrypt($value)
    {
        $key = config('mysql-encrypt.key');
        $quotedKey = DB::getPdo()->quote($key);

        if (is_null($value)) {
            return DB::raw("AES_ENCRYPT(NULL, {$quotedKey})");
        }

        $quotedValue = DB::getPdo()->quote($value);

        return DB::raw("AES_ENCRYPT({$quotedValue}, {$quotedKey})");
    }
}


if (!function_exists('db_decrypt')) {
    /**
     * Decrpyt value.
     *
     * @param mixed $column
     * @return \Illuminate\Database\Query\Expression
     */
    function db_decrypt($column)
    {
        $key = DB::getPdo()->quote(config('mysql-encrypt.key'));

        return DB::raw("AES_DECRYPT({$column}, {$key}) AS `{$column}`");
    }
}


if (!function_exists('db_decrypt_string')) {
    /**
     * Decrpyt value for WHERE clauses with parameterized binding.
     *
     * @param string $column
     * @param string $value
     * @param string $operator
     * @return array [$sql, $bindings]
     */
    function db_decrypt_string($column, $value, $operator = '=')
    {
        $key = DB::getPdo()->quote(config('mysql-encrypt.key'));
        $column = db_encrypt_column($column);
        $sql = "AES_DECRYPT({$column}, {$key}) {$operator} ? COLLATE utf8mb4_general_ci";
        return [$sql, [$value]];
    }
}


if (!function_exists('db_decrypt_string_like')) {
    /**
     * Decrpyt value for LIKE searches with parameterized binding.
     *
     * @param string $column
     * @param string $value
     * @param string $operator
     * @return array [$sql, $bindings]
     */
    function db_decrypt_string_like($column, $value, $operator = 'LIKE')
    {
        $key = DB::getPdo()->quote(config('mysql-encrypt.key'));
        $escaped = str_replace(['%', '_'], ['\\%', '\\_'], $value);
        $column = db_encrypt_column($column);
        $sql = "AES_DECRYPT({$column}, {$key}) {$operator} ? COLLATE utf8mb4_general_ci";
        return [$sql, ["%{$escaped}%"]];
    }
}

if (!function_exists('db_decrypt_string_sort')) {
    /**
     * Decrpyt value for ORDER BY clauses.
     *
     * @param string $column
     * @param string|null $direction asc or desc, in any case; empty means asc
     * @return string
     *
     * @throws \InvalidArgumentException
     */
    function db_decrypt_string_sort($column, $direction)
    {
        $key = DB::getPdo()->quote(config('mysql-encrypt.key'));
        $column = db_encrypt_column($column);
        $direction = strtolower(trim((string) $direction)) ?: 'asc';

        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new InvalidArgumentException('Order direction must be "asc" or "desc".');
        }

        return "AES_DECRYPT({$column}, {$key}) {$direction}";
    }
}
