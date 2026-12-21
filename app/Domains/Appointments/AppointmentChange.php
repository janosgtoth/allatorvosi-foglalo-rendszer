<?php

namespace App\Domains\Appointments;

/**
 * Az AppointmentChanged esemény fajtája (04 spec, „Amit a 04 ad”).
 */
enum AppointmentChange: string
{
    case Requested = 'requested';     // új kézi kérelem (pending)               → átvételi levél
    case Confirmed = 'confirmed';     // automatikus vagy személyzeti foglalás, elfogadás → visszaigazolás
    case Rejected = 'rejected';       //                                         → elutasító levél
    case Expired = 'expired';         //                                         → lejárt kérelem levél
    case Cancelled = 'cancelled';     //                                         → lemondó levél
    case Rescheduled = 'rescheduled'; //                                         → átfoglaló levél
    case Arrived = 'arrived';         // jegy: reserved → waiting                → nincs levél
    case NoShow = 'no_show';          //                                         → nincs levél
    case Completed = 'completed';     // 05: ellátás vége                        → nincs levél
}
