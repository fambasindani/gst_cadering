import { api } from './api';
import type { SuiviActiviteStock, SuiviActiviteStats } from '../types/suivi-activite';

interface ListResponse {
  success: boolean;
  data: {
    data: SuiviActiviteStock[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
  };
  message: string;
}

export const suiviActiviteService = {
  list: (params?: Record<string, string>) =>
    api.get<ListResponse>('/alertes-activite', { params }),

  statistiques: (params?: Record<string, string>) =>
    api.get<{ success: boolean; data: SuiviActiviteStats; message: string }>('/alertes-activite/statistiques', { params }),

  updateStatut: (id: number, statut: 'NOUVEAU' | 'VU' | 'RESOLU') =>
    api.patch<{ success: boolean; data: SuiviActiviteStock; message: string }>(`/alertes-activite/${id}/statut`, { statut }),
};
