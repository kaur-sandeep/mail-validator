<?php

namespace App\Services;

use App\Models\EmailList;
use App\Models\EmailListInsight;

class EmailListInsightService
{
    public function recompute(EmailList $emailList): EmailListInsight
    {
        $results = $emailList->verifications();
        $total = (int) $results->count();
        $clean = (int) $results->clone()->where('status', 'Clean')->count();
        $dirty = (int) $results->clone()->where('status', 'Dirty')->count();
        $risky = (int) $results->clone()->where('status', 'Risky')->count();
        $unknown = (int) $results->clone()->where('status', 'Unknown')->count();
        $disposable = (int) $results->clone()->where('disposable_status', 'detected')->count();
        $role = (int) $results->clone()->where('role_status', 'detected')->count();
        $catchAll = (int) $results->clone()->where('catch_all_status', 'catch_all')->count();
        $percentage = static fn (int $count): float => $total === 0 ? 0 : round($count / $total * 100, 2);
        $notClean = $dirty + $risky + $unknown;
        $estimatedRisk = $total === 0 ? 0 : round(min(100, (($dirty * 1.0) + ($risky * 0.75) + ($unknown * 0.35)) / $total * 100), 2);

        $actions = [];
        if ($dirty > 0) {
            $actions[] = 'Remove addresses with confirmed syntax or routing failures before sending.';
        }
        if ($risky > 0) {
            $actions[] = 'Review risky addresses separately and confirm consent and recipient relevance.';
        }
        if ($unknown > 0) {
            $actions[] = 'Do not treat unknown addresses as deliverable; use a qualified verification source before campaign use.';
        }
        if ($actions === [] && $total > 0) {
            $actions[] = 'No flagged rows were found in the available checks; mailbox deliverability is still not guaranteed.';
        }

        return EmailListInsight::query()->updateOrCreate(
            ['email_list_id' => $emailList->id],
            [
                'total_emails' => $total,
                'clean_percentage' => $percentage($clean),
                'invalid_percentage' => $percentage($dirty),
                'risk_percentage' => $percentage($risky),
                'unknown_percentage' => $percentage($unknown),
                'disposable_percentage' => $percentage($disposable),
                'role_percentage' => $percentage($role),
                'catch_all_percentage' => $percentage($catchAll),
                'estimated_bounce_exposure' => $percentage($notClean),
                'estimated_list_risk' => $estimatedRisk,
                'campaign_readiness' => $total === 0 ? 'insufficient_data' : ($notClean === 0 ? 'no_flags_found' : 'needs_review'),
                'recommended_actions' => $actions,
                'computed_at' => now(),
            ],
        );
    }
}