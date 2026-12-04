<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The activity log grows unbounded otherwise; audit pages filter on it.
// Retention is per plan tier (enterprise keeps seven years), enforced by
// audit:prune — the generic activitylog:prune knows only one window.
Schedule::command('audit:prune')->daily();

// Trial-ending and lapsed billing reminders on each owner's channel.
Schedule::command('billing:remind')->dailyAt('09:00');

// Nightly platform and per-organization metrics rollup for trend charts.
Schedule::command('metrics:snapshot')->dailyAt('01:00');

// Rent ledger: flag newly-overdue leases at 1am, nudge their tenants at
// 3am. Africa/Nairobi wall-clock: the tenants are all Kenyan, and UTC
// midnight would fire texts in the small hours either way.
Schedule::command('rent:flag-overdue')->dailyAt('01:00')->timezone('Africa/Nairobi');

// Foreign-exchange conversion for the reconciliation summary. Daily is
// plenty for display rates; a failed fetch keeps yesterday's rows.
Schedule::command('fx:refresh')->dailyAt('06:00')->timezone('Africa/Nairobi');
Schedule::command('rent:remind-overdue')->dailyAt('03:00')->timezone('Africa/Nairobi');

// Expired leases are history even if nobody clicked: close them after the
// flag job so the morning reads are already truthful.
Schedule::command('leases:close-expired')->dailyAt('01:05')->timezone('Africa/Nairobi');

// Recurring costs post themselves: one approved row per template per
// calendar month, safe to rerun after an outage.
Schedule::command('expense:generate-recurring')->dailyAt('02:00')->timezone('Africa/Nairobi');

// Maintenance SLA enforcement: open requests past their resolve-by climb
// one level per day — assignee first, then owners — each transition
// notifying exactly once.
Schedule::command('maintenance:escalate')->dailyAt('04:00')->timezone('Africa/Nairobi');

// Weekly portfolio digest (numbers + AI narrative) to owners and managers.
Schedule::command('ai:send-digest')->weeklyOn(1, '08:00');

// Monthly tenant statements on each organization's chosen day.
Schedule::command('statements:send-scheduled')->dailyAt('08:00')->timezone('Africa/Nairobi');
Schedule::command('statements:send-owner-scheduled')->dailyAt('08:10')->timezone('Africa/Nairobi');
Schedule::command('statements:send-owner-combined-scheduled')->dailyAt('08:20')->timezone('Africa/Nairobi');

// Board packs (PDF: collection, arrears, P&L) to owners and managers.
// Each pack carries its own cadence in org settings; the command sends
// whatever is due that morning and stamps it so reruns stay quiet.
Schedule::command('board-pack:send')->dailyAt('07:05')->timezone('Africa/Nairobi');
