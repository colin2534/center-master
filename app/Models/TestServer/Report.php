<?php
namespace App\Models\TestServer;
use Illuminate\Database\Eloquent\Model;

class Report extends Model
{
    protected $connection = 'mysql_testserver';
    protected $table = 'report';
    protected $primaryKey = 'report_id';
    const UPDATED_AT = null;
    const CREATED_AT = null;
}
