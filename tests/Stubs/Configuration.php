<?php

namespace AdminUI\AdminUI\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Stand-in for AdminUI's Configuration model, which isn't available under Testbench.
 */
class Configuration extends Model
{
    public $timestamps = false;

    protected $guarded = [];
}
