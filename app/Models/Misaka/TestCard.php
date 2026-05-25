<?php
namespace App\Models\Misaka;
use Illuminate\Database\Eloquent\Model;

class TestCard extends Model
{
    protected $connection = 'mysql_misaka';
    protected $table = 'testcard';
    protected $primaryKey = 'tcid';
    const UPDATED_AT = null;
    const CREATED_AT = null;
}
