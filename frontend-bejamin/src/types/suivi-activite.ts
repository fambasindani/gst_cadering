export interface SuiviActiviteStock {
  id: number;
  date_activite: string;
  nb_entrees: number;
  nb_sorties: number;
  nb_mouvements: number;
  a_alerte: boolean;
  statut: 'NOUVEAU' | 'VU' | 'RESOLU';
  commentaire: string | null;
  created_at: string;
  updated_at: string;
}

export interface SuiviActiviteStats {
  total_alertes: number;
  nouveaux: number;
  vus: number;
  resolus: number;
}
