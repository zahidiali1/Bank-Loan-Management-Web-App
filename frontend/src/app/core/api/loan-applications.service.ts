import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { PagedResponse } from '../models/customer.model';
import { LoanDetail } from '../models/loan.model';
import {
  CollateralPayload,
  LoanApplicationDetail,
  LoanApplicationPayload,
  LoanApplicationSummary,
  RecommendationPayload,
} from '../models/loan-application.model';

interface ApplicationResponse {
  loanApplication: LoanApplicationDetail;
}

export interface DisburseResponse {
  loanApplication: LoanApplicationDetail;
  loan: LoanDetail;
}

@Injectable({ providedIn: 'root' })
export class LoanApplicationsService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/loan-applications`;

  list(
    params: { q?: string; status?: string; customerId?: string; offerId?: string; page?: number; limit?: number } = {},
  ): Observable<PagedResponse<LoanApplicationSummary>> {
    let httpParams = new HttpParams();
    Object.entries(params).forEach(([key, value]) => {
      if (value !== undefined && value !== '') httpParams = httpParams.set(key, String(value));
    });
    return this.http.get<PagedResponse<LoanApplicationSummary>>(this.base, { params: httpParams });
  }

  get(id: string): Observable<ApplicationResponse> {
    return this.http.get<ApplicationResponse>(`${this.base}/${id}`);
  }

  create(payload: Partial<LoanApplicationPayload>): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(this.base, payload);
  }

  update(id: string, payload: Partial<LoanApplicationPayload>): Observable<ApplicationResponse> {
    return this.http.put<ApplicationResponse>(`${this.base}/${id}`, payload);
  }

  delete(id: string): Observable<void> {
    return this.http.delete<void>(`${this.base}/${id}`);
  }

  submit(id: string): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/submit`, {});
  }

  startReview(id: string): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/review`, {});
  }

  recommend(id: string, payload: RecommendationPayload): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/recommendation`, payload);
  }

  approve(id: string, comment: string): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/approve`, { comment });
  }

  reject(id: string, reason: string): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/reject`, { reason });
  }

  disburse(id: string): Observable<DisburseResponse> {
    return this.http.post<DisburseResponse>(`${this.base}/${id}/disburse`, {});
  }

  addComment(id: string, body: string): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/comments`, { body });
  }

  addCollateral(id: string, payload: CollateralPayload): Observable<ApplicationResponse> {
    return this.http.post<ApplicationResponse>(`${this.base}/${id}/collaterals`, payload);
  }

  updateCollateral(
    id: string,
    collateralId: string,
    payload: Partial<CollateralPayload>,
  ): Observable<ApplicationResponse> {
    return this.http.put<ApplicationResponse>(`${this.base}/${id}/collaterals/${collateralId}`, payload);
  }

  deleteCollateral(id: string, collateralId: string): Observable<void> {
    return this.http.delete<void>(`${this.base}/${id}/collaterals/${collateralId}`);
  }
}
