<?php

namespace TCG\Voyager\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @mixin \TCG\Voyager\Voyager
 */
class Voyager extends Facade
{
    /**
     * Get the registered name of the component.
     *
     * @see \TCG\Voyager\Voyager
     *
     * @return string
     */
    protected static function getFacadeAccessor()
    {
        return 'voyager';
    }
}
