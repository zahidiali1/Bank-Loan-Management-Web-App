import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { ComparisonResult, SimulationResult } from '../models/loan-simulation.model';

@Injectable({ providedIn: 'root' })
export class LoanSimulationsService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/loan-simulations`;

  simulate(payload: { customerId: string; offerId: string; amount: string; termMonths: number }): Observable<SimulationResult> {
    return this.http.post<SimulationResult>(this.base, payload);
  }

  compare(payload: { customerId: string; amount: string; termMonths: number }): Observable<ComparisonResult> {
    return this.http.post<ComparisonResult>(`${this.base}/compare`, payload);
  }
}
