<?php

namespace App\Auth\Otp;

/** Same codes as the JSON `status` returned by Ajax::sent_otp. */
enum OtpSendStatus: int
{
    case Failed = 0;      // "Invalid Number or not registered with any account"
    case Sent = 1;        // "OTP sent. Please check your whatsapp."
    case NotApproved = 2; // "Number is not approved."
}
