<?php

namespace App\Console\Commands;

use App\Models\Capital;
use App\Models\Country;
use App\Models\Language;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

#[Signature('countries:sync')]
#[Description('Sync countries, capitals and languages from the REST Countries API')]
class CountriesSync extends Command
{
    // Maximum page size on the REST Countries free tier (100; paid plans allow up to 500) —
    // using the max keeps the number of requests (and rate-limit exposure) as low as possible.
    private const PAGE_LIMIT = 100;

    /**
     * Fetches countries page by page (REST Countries v5 paginates all responses)
     * and upserts them. Aborts on the first failed page rather than skipping it,
     * so a partial API outage never leaves the database in a half-synced state —
     * whatever was already committed on prior pages stays untouched.
     */
    public function handle(): int
    {
        $offset = 0;
        $totalSite = null;
        $created = 0;
        $updated = 0;

        do {
            try {
                // retry() alone only retries connection-level failures; throw() converts
                // non-2xx responses into exceptions too, so retry() catches those as well.
                $response = Http::withToken(config('services.restcountries.key'))
                    ->retry(3, 500)
                    ->throw()
                    ->get(config('services.restcountries.base_url'), [
                        'limit' => self::PAGE_LIMIT,
                        'offset' => $offset,
                        'response_fields' => 'names.common,names.official,codes,region,uuid,continents,descriptions.short,flag.url_svg,capitals,population,subregion,area.kilometers,classification.sovereign,memberships,languages',
                    ]);
            } catch (RequestException $e) {
                Log::error('countries:sync: failed to fetch page', [
                    'offset' => $offset,
                    'message' => $e->getMessage(),
                ]);

                $this->error("Failed at offset {$offset}, stopping. Existing data is untouched.");

                return self::FAILURE;
            }

            $totalSite ??= $response->json('data.meta.total');

            foreach ($response->json('data.objects', []) as $countryData) {
                $country = $this->syncCountry($countryData);

                $country->wasRecentlyCreated ? $created++ : $updated++;
            }

            $more = $response->json('data.meta.more', false);
            $offset += self::PAGE_LIMIT;
        } while ($more);

        $this->info("Synced: {$created} created, {$updated} updated.");

        $totalDb = Country::count();

        if ($totalDb === $totalSite) {
            $this->info("Total countries in database: {$totalDb} (matches API total).");
        } else {
            $this->warn("Mismatch: database has {$totalDb}, but the API reports {$totalSite}.");
        }

        return self::SUCCESS;
    }

    /**
     * Matched by restcountries_uuid, not cca3 (ISO alpha-3 code): the latter
     * isn't guaranteed non-empty/unique across all API entries, while uuid is
     * REST Countries' own internal identifier — always present, guaranteed
     * unique by construction.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncCountry(array $data): Country
    {
        $country = Country::updateOrCreate(
            ['restcountries_uuid' => $data['uuid']],
            [
                'cca3' => $data['codes']['alpha_3'] ?? null,
                'name_common' => $data['names']['common'],
                'name_official' => $data['names']['official'] ?? null,
                'region' => $data['region'] ?? null,
                'continents' => $data['continents'] ?? null,
                'descriptions_short' => $data['descriptions']['short'] ?? null,
                'flag_url' => $data['flag']['url_svg'] ?? null,
                'population' => $data['population'] ?? null,
                'subregion' => filled($data['subregion'] ?? null) ? $data['subregion'] : null,
                'area_km2' => $data['area']['kilometers'] ?? null,
                'sovereign' => $data['classification']['sovereign'] ?? null,
                'memberships' => $this->activeMemberships($data['memberships'] ?? []),
            ]
        );

        foreach ($data['capitals'] ?? [] as $capitalData) {
            Capital::updateOrCreate(
                [
                    'country_id' => $country->id,
                    'name' => $capitalData['name'],
                ],
                $this->verifyCoordinates(
                    $country->name_common,
                    $capitalData['name'],
                    $capitalData['coordinates']['lat'] ?? null,
                    $capitalData['coordinates']['lng'] ?? null
                ),
            );
        }

        $languageIds = [];
        foreach ($data['languages'] ?? [] as $languageData) {
            if (empty($languageData['iso639_3'])) {
                Log::warning('countries:sync: language without iso639_3 skipped', [
                    'country' => $country->name_common,
                    'language' => $languageData['name'] ?? null,
                ]);

                continue;
            }

            $language = Language::updateOrCreate(
                [
                    'iso639_3' => $languageData['iso639_3'],
                ],
                [
                    'name' => $languageData['name'],
                ],
            );

            $languageIds[] = $language->id;
        }

        $country->languages()->sync($languageIds);

        return $country;
    }

    /**
     * @param  array<string, bool>  $memberships
     * @return list<string>
     */
    private function activeMemberships(array $memberships): array
    {
        return array_values(
            collect($memberships)->filter()->keys()->all()
        );
    }

    /**
     * @return array{}|array{lat: float, lng: float}
     */
    private function verifyCoordinates(string $country, string $capital, mixed $lat, mixed $lng): array
    {
        $valid = is_numeric($lat) && is_numeric($lng)
            && $lat >= -90 && $lat <= 90
            && $lng >= -180 && $lng <= 180;

        if (! $valid) {
            Log::warning('countries:sync: invalid coordinates', [
                'country' => $country,
                'capital' => $capital,
                'lat' => $lat,
                'lng' => $lng,
            ]);

            return [];
        }

        return ['lat' => (float) $lat, 'lng' => (float) $lng];
    }
}
