import { api } from './api';
import type { InventaireListResponse, InventaireResponse, InventaireResumeResponse, AjustementResponse, MiseAJourStockResponse, InventaireCreateMultipleResponse } from '../types/validation';

export const inventaireService = {
  list: (params?: Record<string, string>) =>
    api.get<InventaireListResponse>('/config/inventaires', { params }),

  theorique: (magasinId: number) =>
    api.get<{ success: boolean; data: { id_produit: number; nom: string; code_article: string; categorie: string; stock_theorique?: number }[]; message: string }>('/config/inventaires/theorique', { params: { magasin_id: String(magasinId) } }),

  get: (id: number) =>
    api.get<InventaireResponse>(`/config/inventaires/${id}`),

  create: (data: Record<string, string | number>) =>
    api.post<InventaireResponse>('/config/inventaires', data),

  createMultiple: (data: Record<string, unknown>) =>
    api.post<InventaireCreateMultipleResponse>('/config/inventaires/bulk', data),

  update: (id: number, data: Record<string, string | number>) =>
    api.put<InventaireResponse>(`/config/inventaires/${id}`, data),

  delete: (id: number) =>
    api.delete<{ success: boolean; message: string }>(`/config/inventaires/${id}`),

  resume: (periodeId: number) =>
    api.get<InventaireResumeResponse>(`/config/inventaires/periodes/${periodeId}/resume`),

  generateAjustements: (periodeId: number) =>
    api.post<AjustementResponse>(`/config/inventaires/periodes/${periodeId}/generer-ajustements`),

  mettreAJourStock: (periodeId: number) =>
    api.post<MiseAJourStockResponse>(`/config/inventaires/periodes/${periodeId}/mettre-a-jour-stock`),

  validerEtCloturer: (periodeId: number) =>
    api.post<MiseAJourStockResponse>(`/config/inventaires/periodes/${periodeId}/valider-cloturer`),
};
