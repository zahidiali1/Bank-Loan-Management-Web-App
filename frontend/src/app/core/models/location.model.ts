export const OTHER_VALUE = '__OTHER__';

export interface CountryOption {
  code: string;
  name: string;
  continent: string;
}

export interface CountryGroup {
  continent: string;
  countries: CountryOption[];
}

export interface LocationDataset {
  groups: CountryGroup[];
  countries: CountryOption[];
  countryByName: Map<string, string>;
  citiesByCountry: Map<string, string[]>;
}
