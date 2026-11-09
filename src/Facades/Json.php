<?php

namespace AdminUI\AdminUIInstaller\Facades;

use AdminUI\AdminUIInstaller\Services\JsonService;
use Illuminate\Support\Facades\Facade;

/**
 * @method static array get()
 * @method static array forClient(bool $detailed)
 * @method static void set(array $data)
 * @method static mixed getField(string $field)
 * @method static void setField(string $field, mixed $data)
 *
 * @see JsonService
 */
class Json extends Facade
{
    protected static function getFacadeAccessor()
    {
        return JsonService::class;
    }
}
