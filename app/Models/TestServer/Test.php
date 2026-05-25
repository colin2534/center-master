<?php
namespace App\Models\TestServer;
use Illuminate\Database\Eloquent\Model;

class Test extends Model
{
    protected $connection = 'mysql_testserver';
    protected $table = 'test';
    protected $primaryKey = 'test_id';
    const UPDATED_AT = null;
    const CREATED_AT = null;
}
