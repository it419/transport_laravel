<?php

namespace App\Services\Interview;

/** Fixed lists CI3 hard-codes in its interview views and controller. */
final class InterviewLists
{
    /** int_info: "Where did the Candidate find about us" (add_interview.php). */
    public const PLATFORMS = [1 => 'Naukri.com', 2 => 'Linkedin', 3 => 'Newspaper Ad', 4 => 'Reference', 5 => 'Walk In'];

    public const PLATFORM_REFERENCE = 4;

    /** unapprove_reason (Interview::unapprove_candidate). */
    public const UNAPPROVE_REASONS = [1 => 'Higher Salary Expectation', 2 => 'Skills not Satisfactory', 3 => 'Travel Issues', 4 => 'Other'];

    /** Roles CI3 shows Approve/Unapprove to (Interview::interview_listing L189-195). */
    public const APPROVER_ROLES = ['admin', 'hr', 'office_assistant'];

    /** aadhar_number is int(12): every 12-digit Aadhaar CI3 saved became this (decision D2). Laravel does not collect it. */
    public const AADHAAR_CLAMPED = 2147483647;
}
