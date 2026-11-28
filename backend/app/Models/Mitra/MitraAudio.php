<?php

namespace App\Models\Mitra;

use Illuminate\Database\Eloquent\Model;

/** A spoken version of an answer (MP3 on the public disk), made once per language. */
class MitraAudio extends Model
{
    protected $table = 'mitra_audio';

    protected $fillable = ['answer_id', 'lang', 'path', 'bytes'];
}
