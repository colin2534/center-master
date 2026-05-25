<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class WorkflowV2 extends Model
{
    protected $table = 'workflow_v2';
    protected $casts = [
        'input_data' => 'json',
        'output_data' => 'json',
    ];
    protected $attributes = [
        'input_data' => '[]',
        'output_data' => '[]',
    ];
}
