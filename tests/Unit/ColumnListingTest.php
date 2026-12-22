<?php

use Illuminate\Database\Events\MigrationsEnded;
use Illuminate\Database\Events\MigrationsStarted;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use TapanDerasari\MysqlEncrypt\Tests\Models\Testing;

beforeEach(function () {
    Schema::create('testing', function (Blueprint $table) {
        $table->increments('id');
        $table->binary('value', 1024);
        $table->timestamps();
    });

    Testing::create(['value' => 'apple']);
});

function schemaLookups(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $callback();
    DB::disableQueryLog();

    return collect(DB::getQueryLog())
        ->filter(fn ($query) => str_contains($query['query'], 'information_schema'))
        ->count();
}

function addNoteColumn(): void
{
    Schema::table('testing', fn (Blueprint $table) => $table->string('note')->default('hi'));
}

it('looks the table columns up once for repeated reads', function () {
    expect(schemaLookups(function () {
        Testing::all();
        Testing::first();
        Testing::find(1);
    }))->toBe(1);
});

it('looks the columns up again for the next request or queued job', function () {
    Testing::all();
    addNoteColumn();
    app()->forgetScopedInstances();

    expect(Testing::first()->note)->toBe('hi');
});

it('sees columns added while migrations are running', function () {
    Testing::all();
    event(new MigrationsStarted('up'));
    Testing::all();
    addNoteColumn();

    expect(Testing::first()->note)->toBe('hi');

    event(new MigrationsEnded('up'));

    expect(Testing::first()->note)->toBe('hi');
});

it('does not mix up two databases that share a table name', function () {
    Testing::all();
    $original = DB::getDatabaseName();
    DB::statement('CREATE DATABASE mysql_encrypt_pkg_tenant');

    try {
        DB::statement('CREATE TABLE mysql_encrypt_pkg_tenant.testing LIKE testing');
        DB::statement("ALTER TABLE mysql_encrypt_pkg_tenant.testing ADD note VARCHAR(10) DEFAULT 'tenant'");
        DB::statement('USE mysql_encrypt_pkg_tenant');
        DB::connection()->setDatabaseName('mysql_encrypt_pkg_tenant');
        Testing::create(['value' => 'pear']);

        expect(Testing::first()->note)->toBe('tenant');
    } finally {
        DB::statement("USE `{$original}`");
        DB::connection()->setDatabaseName($original);
        DB::statement('DROP DATABASE mysql_encrypt_pkg_tenant');
    }
});

it('does not remember a table that did not exist yet', function () {
    Schema::rename('testing', 'testing_old');
    rescue(fn () => Testing::all(), report: false);
    Schema::rename('testing_old', 'testing');

    expect(Testing::first()->value)->toBe('apple');
});
