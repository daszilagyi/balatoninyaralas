<?php

namespace App\Mcp;

use App\Landing\Blocks\ResultBlock;
use App\Landing\HtmlLanding;
use App\Models\Landing;
use App\Support\Site;

/**
 * Landingek leírása Claude-nak: állapot, élő és előnézeti linkek, nyelvenként mi hiányzik.
 * Személyes adatot (leadek) nem tartalmaz.
 */
final class LandingPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Landing $landing): array
    {
        $links = [];
        foreach ($landing->liveLocales() as $locale) {
            $links[$locale] = $landing->liveUrl($locale);
        }

        return [
            'id' => $landing->getKey(),
            'cim' => $landing->adminTitle(),
            'allapot' => $landing->status->getLabel(),
            'tipus' => HtmlLanding::isHtml($landing->workingCopy()) ? 'saját HTML' : 'blokkos',
            'elo_nyelvek' => $landing->liveLocales(),
            'elo_linkek' => $links,
            'publikalatlan_valtozas' => $landing->hasUnpublishedChanges(),
            'modositva' => $landing->updated_at?->timezone(config('app.timezone'))->format('Y-m-d H:i'),
        ];
    }

    /**
     * A munkapéldány állapota: nyelvenként előnézeti link vagy a hiányzó elemek listája.
     *
     * @return array<string, mixed>
     */
    public static function draftStatus(Landing $landing): array
    {
        $data = $landing->workingCopy();
        $languages = [];

        foreach (Site::locales() as $locale) {
            $missing = array_values(Landing::missingMessages($data, $locale));
            $languages[$locale] = [
                'teljes' => $missing === [],
                'elonezet' => $landing->previewUrl($locale),
                'hianyzik' => $missing,
            ];
        }

        $result = collect($data['blocks'] ?? [])->first(fn (mixed $block) => is_array($block) && ($block['type'] ?? null) === 'result');
        $hidden = $result === null ? [] : ResultBlock::hiddenAccommodations(is_array($result['data'] ?? null) ? $result['data'] : []);

        return [
            'nyelvek' => $languages,
            'figyelmeztetes' => $hidden === [] ? null : 'Ezeket a szállásokat az eredmény nem mutatja meg, mert nincsenek jóváhagyva vagy ki vannak kapcsolva a katalógusban: '.implode(', ', $hidden).'.',
            'megjegyzes' => 'Az előnézeti linkek '.Landing::PREVIEW_DAYS.' napig érvényesek. Élesben csak a teljes nyelvek jelennek meg; a magyar kötelező a publikáláshoz.',
        ];
    }
}
