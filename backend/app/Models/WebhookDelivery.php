<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Envoi de webhook déjà traité (idempotence). */
class WebhookDelivery extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $guarded = ['*'];
}
