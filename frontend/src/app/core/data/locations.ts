import { CountryGroup, CountryOption, LocationDataset } from '../models/location.model';

// City data comes from the `cities.json` package (CC BY 4.0, https://github.com/lutangar/cities.json).
type CountryContinent = { country: string; continent: string };
type CountryAbbreviation = { country: string; abbreviation: string };
type CityRecord = { name: string; country: string };

const CONTINENTS = ['Asia', 'Africa', 'Europe', 'North America', 'South America'];

let cached: Promise<LocationDataset> | null = null;

/** Lazily loads the country/city datasets once, then reuses the result. */
export function loadLocations(): Promise<LocationDataset> {
  cached ??= buildLocations();
  return cached;
}

async function buildLocations(): Promise<LocationDataset> {
  const [continents, abbreviations, cities] = await Promise.all([
    import('country-json/src/country-by-continent.json').then((m) => m.default as CountryContinent[]),
    import('country-json/src/country-by-abbreviation.json').then((m) => m.default as CountryAbbreviation[]),
    import('cities.json').then((m) => (m.default ?? m) as unknown as CityRecord[]),
  ]);

  const codes = new Map<string, string>();
  for (const row of abbreviations) {
    if (row.abbreviation) {
      codes.set(row.country, row.abbreviation);
    }
  }

  const countries: CountryOption[] = [];
  const seen = new Set<string>();
  for (const row of continents) {
    const code = codes.get(row.country);
    if (!code || !CONTINENTS.includes(row.continent) || seen.has(code)) {
      continue;
    }
    seen.add(code);
    countries.push({ code, name: row.country, continent: row.continent });
  }
  countries.sort((a, b) => a.name.localeCompare(b.name));

  const groups: CountryGroup[] = CONTINENTS.map((continent) => ({
    continent,
    countries: countries.filter((c) => c.continent === continent),
  })).filter((group) => group.countries.length > 0);

  const cityNames = new Map<string, Set<string>>();
  for (const city of cities) {
    const name = city.name?.trim();
    if (!name || !city.country) {
      continue;
    }
    const set = cityNames.get(city.country) ?? new Set<string>();
    set.add(name);
    cityNames.set(city.country, set);
  }
  const citiesByCountry = new Map<string, string[]>();
  for (const [code, names] of cityNames) {
    citiesByCountry.set(code, Array.from(names).sort((a, b) => a.localeCompare(b)));
  }

  const countryByName = new Map(countries.map((c) => [c.name, c.code]));

  return { groups, countries, countryByName, citiesByCountry };
}
