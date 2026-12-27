import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { PagedResponse } from '../models/customer.model';
import {
  LoanDetail,
  LoanSummary,
  RecordRepaymentResponse,
  RepaymentDetail,
  RepaymentPayload,
} from '../models/loan.model';

interface LoanResponse {
  loan: LoanDetail;
}

@Injectable({ providedIn: 'root' })
export class LoansService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/loans`;

  list(
    params: { q?: string; status?: string; customerId?: string; page?: number; limit?: number } = {},
  ): Observable<PagedResponse<LoanSummary>> {
    let httpParams = new HttpParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== '') httpParams = httpParams.set(key, String(value));
    });
    return this.http.get<PagedResponse<LoanSummary>>(this.base, { params: httpParams });
  }

  get(id: string): Observable<LoanResponse> {
    return this.http.get<LoanResponse>(`${this.base}/${id}`);
  }

  recordRepayment(id: string, payload: RepaymentPayload): Observable<RecordRepaymentResponse> {
    return this.http.post<RecordRepaymentResponse>(`${this.base}/${id}/repayments`, payload);
  }

  listRepayments(id: string): Observable<{ items: RepaymentDetail[] }> {
    return this.http.get<{ items: RepaymentDetail[] }>(`${this.base}/${id}/repayments`);
  }
}
