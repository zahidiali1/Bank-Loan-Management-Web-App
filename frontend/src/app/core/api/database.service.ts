import { HttpClient, HttpParams, HttpResponse } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  AddColumnPayload,
  CreateTablePayload,
  DatabaseRowsParams,
  DatabaseRowsResponse,
  DatabaseTableDetail,
  DatabaseTableSummary,
  SqlResult,
} from '../models/database.model';

interface TablesResponse {
  items: DatabaseTableSummary[];
}

interface TableResponse {
  table: DatabaseTableDetail;
}

interface RowResponse {
  row: Record<string, unknown>;
}

@Injectable({ providedIn: 'root' })
export class DatabaseService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/admin/database`;

  tables(): Observable<TablesResponse> {
    return this.http.get<TablesResponse>(`${this.base}/tables`);
  }

  table(name: string): Observable<TableResponse> {
    return this.http.get<TableResponse>(`${this.base}/tables/${encodeURIComponent(name)}`);
  }

  createTable(payload: CreateTablePayload): Observable<TableResponse> {
    return this.http.post<TableResponse>(`${this.base}/tables`, payload);
  }

  addColumn(name: string, payload: AddColumnPayload): Observable<TableResponse> {
    return this.http.post<TableResponse>(
      `${this.base}/tables/${encodeURIComponent(name)}/columns`,
      payload,
    );
  }

  rows(name: string, params: DatabaseRowsParams = {}): Observable<DatabaseRowsResponse> {
    let httpParams = new HttpParams();
    for (const [key, value] of Object.entries(params)) {
      if (value !== undefined && value !== null && value !== '') {
        httpParams = httpParams.set(key, String(value));
      }
    }
    return this.http.get<DatabaseRowsResponse>(`${this.base}/tables/${encodeURIComponent(name)}/rows`, {
      params: httpParams,
    });
  }

  createRow(name: string, values: Record<string, unknown>): Observable<RowResponse> {
    return this.http.post<RowResponse>(`${this.base}/tables/${encodeURIComponent(name)}/rows`, { values });
  }

  updateRow(
    name: string,
    primaryKey: Record<string, unknown>,
    values: Record<string, unknown>,
  ): Observable<RowResponse> {
    return this.http.post<RowResponse>(`${this.base}/tables/${encodeURIComponent(name)}/rows/update`, {
      primaryKey,
      values,
    });
  }

  deleteRow(name: string, primaryKey: Record<string, unknown>): Observable<{ message: string }> {
    return this.http.post<{ message: string }>(
      `${this.base}/tables/${encodeURIComponent(name)}/rows/delete`,
      { primaryKey },
    );
  }

  executeSql(sql: string): Observable<SqlResult> {
    return this.http.post<SqlResult>(`${this.base}/sql`, { sql });
  }

  exportTable(name: string, params: DatabaseRowsParams = {}): Observable<HttpResponse<Blob>> {
    let httpParams = new HttpParams();
    for (const [key, value] of Object.entries(params)) {
      if (value !== undefined && value !== null && value !== '') {
        httpParams = httpParams.set(key, String(value));
      }
    }
    return this.http.get(`${this.base}/tables/${encodeURIComponent(name)}/export`, {
      params: httpParams,
      observe: 'response',
      responseType: 'blob',
    });
  }
}
