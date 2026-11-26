<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Legacy table interview_candidate (CI3 Interview + Staff_api). int_id is assigned by InterviewCandidates::create. */
class InterviewCandidate extends Model
{
    protected $table = 'interview_candidate';

    protected $primaryKey = 'int_id';

    public $incrementing = false;

    public $timestamps = false;

    protected $guarded = [];
}
