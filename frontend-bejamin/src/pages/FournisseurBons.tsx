import { useCallback, useEffect, useState } from 'react';
import { useNavigate, useParams, useSearchParams } from 'react-router-dom';
import { Button } from '../components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/card';
import {
  ArrowLeft, Building2, Calendar, FileText, RefreshCw,
} from 'lucide-react';
import { cn } from '../lib/utils';
import { formatCurrency } from '../lib/format';
import { dashboardService } from '../services/dashboard';
import type { BonsFournisseurResponse } from '../types/dashboard';
import Skeleton from 'react-loading-skeleton';
import 'react-loading-skeleton/dist/skeleton.css';

type FournisseurDetail = BonsFournisseurResponse['data'];

function formatDateFr(value?: string | null): string {
  if (!value) return '-';
  const [datePart] = value.split('T');
  const [y, m, d] = datePart.split('-');
  if (!y || !m || !d) {
    const parsed = new Date(value);
    return Number.isNaN(parsed.getTime()) ? '-' : parsed.toLocaleDateString('fr-FR');
  }
  return `${d}/${m}/${y}`;
}

const STATUT_VALIDATION_CLASS: Record<string, string> = {
  'VALIDÉ': 'bg-emerald-50 text-emerald-700 border-emerald-200',
  'EN ATTENTE': 'bg-amber-50 text-amber-700 border-amber-200',
  'REJETÉ': 'bg-red-50 text-red-700 border-red-200',
};

export function FournisseurBons() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [searchParams] = useSearchParams();
  const dateDebut = searchParams.get('date_debut') ?? '';
  const dateFin = searchParams.get('date_fin') ?? '';

  const [detail, setDetail] = useState<FournisseurDetail | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const fetchData = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const params: Record<string, string> = {};
      if (dateDebut) params.date_debut = dateDebut;
      if (dateFin) params.date_fin = dateFin;
      const res = await dashboardService.bonsFournisseur(Number(id), params);
      if (res.success) {
        setDetail(res.data);
      }
    } catch (err) {
      const e = err as { message?: string; error?: string };
      setError(e?.error || e?.message || 'Impossible de charger les bons de commande du fournisseur');
    } finally {
      setLoading(false);
    }
  }, [id, dateDebut, dateFin]);

  useEffect(() => {
    fetchData();
  }, [fetchData]);

  const bons = detail?.bons ?? [];
  const fournisseurNom = detail?.fournisseur?.nom ?? 'Fournisseur';
  const periode = dateDebut || dateFin
    ? `${dateDebut ? formatDateFr(dateDebut) : '...'} au ${dateFin ? formatDateFr(dateFin) : '...'}`
    : '6 derniers mois';

  return (
    <div className="space-y-6 animate-in fade-in duration-500">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-start gap-3">
          <Button variant="outline" size="sm" onClick={() => navigate('/dashboard')}>
            <ArrowLeft className="w-4 h-4" />
            Tableau de bord
          </Button>
          <div>
            <p className="text-xs uppercase tracking-wide text-gray-400 font-semibold">Détail du fournisseur</p>
            <h1 className="text-2xl font-bold text-gray-900 flex items-center gap-2">
              <Building2 className="w-6 h-6 text-emerald-600" />
              {loading && !detail ? <Skeleton width={220} height={24} /> : fournisseurNom}
            </h1>
          </div>
        </div>
        <Button variant="outline" size="sm" onClick={fetchData} disabled={loading}>
          <RefreshCw className={cn('w-4 h-4', loading && 'animate-spin')} />
          Actualiser
        </Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <Card className="border-gray-100 shadow-sm">
          <CardContent className="p-4 flex items-center gap-3">
            <span className="p-2.5 rounded-xl bg-emerald-50 text-emerald-600">
              <FileText className="w-5 h-5" />
            </span>
            <div>
              <p className="text-xs text-gray-500">Bons de commande</p>
              <p className="text-xl font-bold text-gray-900">
                {loading && !detail ? <Skeleton width={40} height={20} /> : detail?.total_commandes ?? 0}
              </p>
            </div>
          </CardContent>
        </Card>
        <Card className="border-gray-100 shadow-sm">
          <CardContent className="p-4 flex items-center gap-3">
            <span className="p-2.5 rounded-xl bg-amber-50 text-amber-600">
              <span className="font-bold text-sm">$</span>
            </span>
            <div>
              <p className="text-xs text-gray-500">Montant total</p>
              <p className="text-xl font-bold text-emerald-700">
                {loading && !detail ? <Skeleton width={100} height={20} /> : formatCurrency(detail?.total_montant ?? 0)}
              </p>
            </div>
          </CardContent>
        </Card>
        <Card className="border-gray-100 shadow-sm">
          <CardContent className="p-4 flex items-center gap-3">
            <span className="p-2.5 rounded-xl bg-blue-50 text-blue-600">
              <Calendar className="w-5 h-5" />
            </span>
            <div>
              <p className="text-xs text-gray-500">Période</p>
              <p className="text-sm font-semibold text-gray-900">{periode}</p>
            </div>
          </CardContent>
        </Card>
      </div>

      <Card className="border-gray-100 shadow-sm">
        <CardHeader className="pb-3 border-b border-gray-100">
          <CardTitle className="text-lg font-bold text-gray-800 flex items-center gap-2">
            <span className="p-2 rounded-lg bg-emerald-50 text-emerald-600">
              <FileText className="w-4 h-4" />
            </span>
            Bons de commande — {fournisseurNom}
            {detail && (
              <span className="ml-1 text-sm font-normal text-gray-500">
                ({detail.total_commandes} bon{detail.total_commandes > 1 ? 's' : ''} · {formatCurrency(detail.total_montant)})
              </span>
            )}
          </CardTitle>
        </CardHeader>
        <CardContent className="pt-5">
          {error ? (
            <div className="text-center py-10 text-sm text-red-600">{error}</div>
          ) : loading ? (
            <div className="space-y-3">
              {Array.from({ length: 6 }).map((_, i) => (
                <Skeleton key={i} height={30} />
              ))}
            </div>
          ) : !bons.length ? (
            <div className="text-center py-12 text-sm text-gray-400">
              Aucun bon de commande sur la période
            </div>
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-sm">
                <thead>
                  <tr className="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                    <th className="py-3 pr-4">N° bon</th>
                    <th className="py-3 pr-4">Date</th>
                    <th className="py-3 pr-4 text-right">Montant</th>
                    <th className="py-3 text-right">Statut</th>
                  </tr>
                </thead>
                <tbody>
                  {bons.map((b) => (
                    <tr key={b.id} className="border-b border-gray-100 last:border-0 hover:bg-gray-50/60">
                      <td className="py-3 pr-4 font-mono text-xs text-gray-800">{b.numero_commande}</td>
                      <td className="py-3 pr-4 text-gray-600">{formatDateFr(b.date_commande)}</td>
                      <td className="py-3 pr-4 text-right font-semibold text-gray-900">
                        {formatCurrency(Number(b.montant_total_ht))}
                      </td>
                      <td className="py-3 text-right">
                        <span className={cn(
                          'inline-flex items-center px-2 py-0.5 rounded-full border text-[11px] font-medium',
                          STATUT_VALIDATION_CLASS[b.statut_validation] ?? 'bg-gray-50 text-gray-600 border-gray-200',
                        )}>
                          {b.statut_validation || b.statut}
                        </span>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </CardContent>
      </Card>
    </div>
  );
}
