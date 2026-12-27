import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { PagedResponse } from '../models/customer.model';
import { RepaymentDetail, RepaymentSummary } from '../models/loan.model';

interface RepaymentResponse {
  repayment: RepaymentDetail;
}

@Injectable({ providedIn: 'root' })
export class RepaymentsService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/repayments`;

  list(
    params: { q?: string; loanId?: string; method?: string; page?: number; limit?: number } = {},
  ): Observable<PagedResponse<RepaymentSummary>> {
    let httpParams = new HttpParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== '') httpParams = httpParams.set(key, String(value));
    });
    return this.http.get<PagedResponse<RepaymentSummary>>(this.base, { params: httpParams });
  }

  get(id: string): Observable<RepaymentResponse> {
    return this.http.get<RepaymentResponse>(`${this.base}/${id}`);
  }
}
