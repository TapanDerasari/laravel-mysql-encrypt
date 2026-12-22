<?php

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use TapanDerasari\MysqlEncrypt\Tests\Models\Testing;

beforeEach(function () {
    Schema::create('testing', function (Blueprint $table) {
        $table->increments('id');
        $table->binary('value', 1024);
        $table->timestamps();
    });

    foreach (['banana', 'apple', 'cherry'] as $value) {
        Testing::create(['value' => $value]);
    }
});

it('rejects an order direction that is not asc or desc', function (string $scope) {
    expect(fn () => Testing::query()->{$scope}('value', 'asc, (SELECT SLEEP(5))'))
        ->toThrow(InvalidArgumentException::class);
})->with(['orderByEncrypted', 'orderByEncryptedSort']);

it('still sorts for every direction spelling that worked before', function ($direction, array $expected) {
    expect(Testing::query()->orderByEncrypted('value', $direction)->pluck('value', 'id')->values()->all())
        ->toBe($expected);
})->with([
    ['asc', ['apple', 'banana', 'cherry']],
    ['ASC', ['apple', 'banana', 'cherry']],
    ['', ['apple', 'banana', 'cherry']],
    [null, ['apple', 'banana', 'cherry']],
    ['desc', ['cherry', 'banana', 'apple']],
    [' DESC ', ['cherry', 'banana', 'apple']],
]);

it('treats an injected column as an unknown column instead of running it', function (string $scope, string $argument) {
    expect(fn () => Testing::query()->{$scope}("value, 'x') OR 1=1 -- ", $argument)->get())
        ->toThrow(QueryException::class, 'Unknown column');
})->with([
    ['orderByEncrypted', 'asc'],
    ['orderByEncryptedSort', 'asc'],
    ['whereEncrypted', 'apple'],
    ['whereNotEncrypted', 'apple'],
    ['whereEncryptedLike', 'apple'],
]);

it('leaves ordinary column names exactly as they were in the SQL', function (string $column) {
    expect(db_decrypt_string($column, 'x')[0])->toStartWith("AES_DECRYPT({$column}, ");
    expect(db_decrypt_string_like($column, 'x')[0])->toStartWith("AES_DECRYPT({$column}, ");
    expect(db_decrypt_string_sort($column, 'asc'))->toBe("AES_DECRYPT({$column}, 'secret') asc");
})->with(['value', 'testing.value', 'db.testing.value', '`value`', '`testing`.`value`', '`first name`']);

it('accepts a raw expression as the column', function () {
    expect(db_decrypt_string_sort(DB::raw('COALESCE(a, b)'), 'asc'))
        ->toBe("AES_DECRYPT(COALESCE(a, b), 'secret') asc");
});

it('escapes backticks in the validator column', function (string $rule) {
    $validator = Validator::make(['v' => 'nope'], ['v' => [$rule . ':testing,value`) OR 1=1 -- ']]);

    expect(fn () => $validator->passes())->toThrow(QueryException::class, 'Unknown column');
})->with(['unique_encrypted', 'exists_encrypted']);
