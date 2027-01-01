export type DatabaseColumnCategory =
  | 'uuid'
  | 'string'
  | 'text'
  | 'boolean'
  | 'integer'
  | 'decimal'
  | 'date'
  | 'datetime'
  | 'json'
  | 'binary';

export interface DatabaseTableSummary {
  name: string;
  rowCount: number;
  primaryKey: string[];
}

export interface DatabaseColumn {
  name: string;
  dbType: string;
  category: DatabaseColumnCategory;
  nullable: boolean;
  hasDefault: boolean;
  default: string | number | boolean | null;
  autoincrement: boolean;
  length: number | null;
  precision: number | null;
  scale: number | null;
  primaryKey: boolean;
}

export interface DatabaseTableDetail {
  name: string;
  primaryKey: string[];
  columns: DatabaseColumn[];
}

export interface DatabaseRowsResponse {
  items: Record<string, unknown>[];
  columns: string[];
  total: number;
  page: number;
  limit: number;
  pages: number;
  sortBy: string;
  sortDir: 'asc' | 'desc';
}

export interface DatabaseRowsParams {
  q?: string;
  sortBy?: string;
  sortDir?: 'asc' | 'desc';
  page?: number;
  limit?: number;
}

export interface SqlResult {
  kind: 'query' | 'statement';
  columns: string[];
  rows: Record<string, unknown>[];
  affectedRows: number | null;
  truncated: boolean;
}

export type DatabaseColumnType =
  | 'string'
  | 'text'
  | 'integer'
  | 'bigint'
  | 'decimal'
  | 'boolean'
  | 'date'
  | 'datetime'
  | 'json'
  | 'uuid';

export interface NewColumnDefinition {
  name: string;
  type: DatabaseColumnType;
  nullable: boolean;
}

export interface CreateTablePayload {
  name: string;
  idType: 'serial' | 'uuid' | 'none';
  columns: NewColumnDefinition[];
}

export interface AddColumnPayload {
  name: string;
  type: DatabaseColumnType;
  nullable: boolean;
  default?: string | null;
}
