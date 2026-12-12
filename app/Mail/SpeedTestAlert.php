<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

class SpeedTestAlert extends Mailable
{
    public function __construct(public readonly object $result) {}

    public function build(): self
    {
        return $this->subject('Speed Test: '.$this->result->name)
            ->view('emails.speed-test');
    }
}
