<?php

namespace App\Services\Scheduling;

use App\Models\PublicationSlot;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Carbon;

/**
 * Scheduling PROPRE a L5 (§6.10) :
 *  - aucun creneau herite du planning YouTube L4 ;
 *  - slots L5 configurables (table l5_publication_slots) ;
 *  - espacement minimum entre publications d'un meme compte ;
 *  - plafond quotidien par compte ;
 *  - adaptation au volume reel : plus de videos => plus de posts places,
 *    sans depasser les limites documentees par plateforme.
 */
class PublicationScheduler
{
    public function computeNextSlot(SocialPost $post, SocialAccount $account): ?Carbon
    {
        $now = now();

        // 1) Derniere publication du compte + espacement minimum.
        $lastPublish = $account->last_publish_at;
        $minInterval = (int) config('ytauto.publish.min_interval_minutes', 45);
        $earliest = $lastPublish ? Carbon::parse($lastPublish)->addMinutes($minInterval) : $now;

        // 2) Plafond quotidien du compte (pacer).
        if ($this->accountDailyCount($account) >= (int) config('ytauto.publish.daily_cap_per_account', 12)) {
            $earliest = $earliest->copy()->startOfDay()->addDay()->addMinutes(5);
        }
        if ($earliest->lessThan($now)) {
            $earliest = $now;
        }

        // 3) Prochain slot L5 actif compatible (locale/plateforme).
        $candidate = $this->nextActiveSlot($earliest, $post->locale, $post->platform, $account);

        return $candidate;
    }

    /**
     * Recherche le prochain slot actif (dans les 14 prochains jours) dont la
     * capacite restante (post deja places dans ce slot) n'est pas atteinte.
     */
    private function nextActiveSlot(Carbon $earliest, ?string $locale, string $platform, SocialAccount $account): ?Carbon
    {
        $slots = PublicationSlot::where('is_active', 1)->get();

        // Aucun slot configure : publication directe des que l'espacement le
        // permet (mode "flux" : adaptatif au volume reel de videos L4).
        if ($slots->isEmpty()) {
            return $earliest;
        }

        for ($day = 0; $day <= 14; $day++) {
            $date = $earliest->copy()->startOfDay()->addDays($day);

            foreach ($slots->sortBy('time_of_day') as $slot) {
                if (! $this->slotMatches($slot, $locale, $platform)) {
                    continue;
                }
                $candidate = $date->copy()->setTimeFromTimeString($slot->time_of_day);
                if ($candidate->lessThan($earliest)) {
                    continue;
                }

                // Capacite restante du slot (posts deja programmes a ce creneau).
                $used = SocialPost::whereDate('scheduled_at', $candidate->toDateString())
                    ->whereTime('scheduled_at', $candidate->format('H:i'))
                    ->where('status', SocialPost::STATUS_SCHEDULED)
                    ->when($slot->platform, fn ($q) => $q->where('platform', $slot->platform))
                    ->when($slot->locale, fn ($q) => $q->where('locale', $slot->locale))
                    ->count();

                if ($used < (int) $slot->max_posts) {
                    return $candidate;
                }
            }
        }

        // Slots satures : repli sur flux (espacement seul) apres 14 jours.
        return $earliest->addDays(14);
    }

    private function slotMatches(object $slot, ?string $locale, string $platform): bool
    {
        if ($slot->locale !== null && $slot->locale !== '' && $slot->locale !== $locale) {
            return false;
        }
        if ($slot->platform !== null && $slot->platform !== '' && $slot->platform !== $platform) {
            return false;
        }
        return true;
    }

    private function accountDailyCount(SocialAccount $account): int
    {
        $date = $account->publish_count_date ?? now()->toDateString();
        if ($date !== now()->toDateString()) {
            return 0;
        }
        return (int) ($account->publish_count_today ?? 0);
    }

    public function registerPublishedNow(SocialAccount $account): void
    {
        if (($account->publish_count_date ?? null) !== now()->toDateString()) {
            $account->publish_count_date = now()->toDateString();
            $account->publish_count_today = 1;
        } else {
            $account->publish_count_today = (int) $account->publish_count_today + 1;
        }
        $account->last_publish_at = now();
        $account->save();
    }
}
