import { api } from './api';
import type { DashboardResponse, BonsFournisseurResponse } from '../types/dashboard';

export const dashboardService = {
  get: (params?: Record<string, string>) =>
    api.get<DashboardResponse>('/dashboard', { params }),

  bonsFournisseur: (fournisseurId: number, params?: Record<string, string>) =>
    api.get<BonsFournisseurResponse>(`/dashboard/fournisseur/${fournisseurId}/bons`, { params }),
};
