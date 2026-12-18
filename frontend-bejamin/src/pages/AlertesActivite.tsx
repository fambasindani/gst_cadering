import { useCallback, useEffect, useState } from 'react';
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/card';
import {
  Table, TableBody, TableCell, TableHead, TableHeader, TableRow,
} from '../components/ui/table';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { DataTablePagination } from '../components/ui/DataTablePagination';
import { useToast } from '../hooks/useToast';
import { suiviActiviteService } from '../services/suivi-activite';
import type { SuiviActiviteStock, SuiviActiviteStats } from '../types/suivi-activite';
import { RefreshCw, AlertTriangle, Calendar, CheckCircle2, Eye, CheckCheck, PackageOpen, Download, FileSpreadsheet } from 'lucide-react';
import { cn } from '../lib/utils';
import { PDFDownloadLink } from '@react-pdf/renderer';
import { RapportTablePDF } from '../components/pdf/RapportTablePDF';
import type { Column } from '../components/pdf/RapportTablePDF';
import { downloadCsv } from '../lib/exportCsv';

function formatDateFr(iso: string): string {
  if (!iso) return '';
  const datePart = iso.split('T')[0];
  const [y, m, d] = datePart.split('-');
  return `${d}/${m}/${y}`;
}

const STATUT_CONFIG: Record<string, { label: string; className: string }> = {
  NOUVEAU: { label: 'Nouveau', className: 'bg-amber-50 text-amber-700 border-amber-200' },
  VU: { label: 'Vu', className: 'bg-blue-50 text-blue-700 border-blue-200' },
  RESOLU: { label: 'Résolu', className: 'bg-emerald-50 text-emerald-700 border-emerald-200' },
};

export function AlertesActivite() {
  const { toast } = useToast();
  const today = new Date().toISOString().split('T')[0];
  const firstOfMonth = (() => {
    const d = new Date();
    d.setDate(1);
    return d.toISOString().split('T')[0];
  })();

  const [dateDebut, setDateDebut] = useState(firstOfMonth);
  const [dateFin, setDateFin] = useState(today);
  const [items, setItems] = useState<SuiviActiviteStock[]>([]);
  const [pdfItems, setPdfItems] = useState<SuiviActiviteStock[]>([]);
  const [stats, setStats] = useState<SuiviActiviteStats | null>(null);
  const [loading, setLoading] = useState(true);
  const [currentPage, setCurrentPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [pageSize, setPageSize] = useState(20);
  const [updatingId, setUpdatingId] = useState<number | null>(null);

  const buildParams = useCallback(() => ({
    date_debut: dateDebut,
    date_fin: dateFin,
    per_page: String(pageSize),
    page: String(currentPage),
  }), [dateDebut, dateFin, pageSize, currentPage]);

  const fetchStats = useCallback(async () => {
    try {
      const res = await suiviActiviteService.statistiques({ date_debut: dateDebut, date_fin: dateFin });
      if (res.success) setStats(res.data);
    } catch {
      //
    }
  }, [dateDebut, dateFin]);

  const fetchData = useCallback(async () => {
    setLoading(true);
    try {
      const res = await suiviActiviteService.list(buildParams());
      if (res.success) {
        setItems(res.data.data);
        setCurrentPage(res.data.current_page);
        setLastPage(res.data.last_page);
        setTotal(res.data.total);
      }
    } catch {
      //
    } finally {
      setLoading(false);
    }
  }, [buildParams]);

  const fetchAll = useCallback(async () => {
    try {
      const res = await suiviActiviteService.list({ date_debut: dateDebut, date_fin: dateFin, per_page: '1000', page: '1' });
      if (res.success) setPdfItems(res.data.data);
    } catch {
      //
    }
  }, [dateDebut, dateFin]);

  useEffect(() => {
    fetchData();
    fetchStats();
    fetchAll();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [fetchData, fetchStats, fetchAll]);

  const handleGenerer = () => {
    setCurrentPage(1);
    fetchData();
    fetchStats();
    fetchAll();
  };

  const exportCsv = async () => {
    await downloadCsv('/alertes-activite/export', { date_debut: dateDebut, date_fin: dateFin }, 'alertes-activite.csv');
  };

  const pdfColumns: Column[] = [
    { key: 'date', label: 'Date', width: '18%', render: (r) => r.date },
    { key: 'nb_entrees', label: 'Entrées', width: '16%', align: 'right', render: (r) => r.nb_entrees },
    { key: 'nb_sorties', label: 'Sorties', width: '16%', align: 'right', render: (r) => r.nb_sorties },
    { key: 'nb_mouvements', label: 'Mouvements', width: '18%', align: 'right', render: (r) => r.nb_mouvements },
    { key: 'statut', label: 'Statut', width: '16%', render: (r) => r.statut },
  ];

  const pdfRows = pdfItems.map((a) => ({
    date: formatDateFr(a.date_activite),
    nb_entrees: String(a.nb_entrees),
    nb_sorties: String(a.nb_sorties),
    nb_mouvements: String(a.nb_mouvements),
    statut: STATUT_CONFIG[a.statut]?.label ?? a.statut,
  }));

  const handleUpdateStatut = async (id: number, statut: 'VU' | 'RESOLU') => {
    setUpdatingId(id);
    try {
      const res = await suiviActiviteService.updateStatut(id, statut);
      if (res.success) {
        toast(statut === 'VU' ? 'Alerte marquée comme vue' : 'Alerte marquée comme résolue', 'success');
        fetchData();
        fetchStats();
      }
    } catch {
      toast('Erreur lors de la mise à jour', 'error');
    } finally {
      setUpdatingId(null);
    }
  };

  const statCards = [
    { title: 'Total alertes', value: stats?.total_alertes ?? 0, icon: AlertTriangle, color: 'bg-amber-50', iconColor: 'text-amber-600' },
    { title: 'Nouveaux', value: stats?.nouveaux ?? 0, icon: PackageOpen, color: 'bg-orange-50', iconColor: 'text-orange-600' },
    { title: 'Vus', value: stats?.vus ?? 0, icon: Eye, color: 'bg-blue-50', iconColor: 'text-blue-600' },
    { title: 'Résolus', value: stats?.resolus ?? 0, icon: CheckCheck, color: 'bg-emerald-50', iconColor: 'text-emerald-600' },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-gray-900">Alertes d'activité</h1>
          <p className="text-sm text-gray-500 mt-1">Jours sans entrée ni sortie de stock</p>
        </div>
        <div className="flex items-center gap-2">
          {pdfItems.length > 0 && (
            <Button variant="outline" onClick={() => { exportCsv().catch(() => {}); }} className="border-gray-300 text-gray-700 hover:bg-gray-50">
              <FileSpreadsheet className="w-4 h-4 mr-1.5" /> CSV / Excel
            </Button>
          )}
          {pdfItems.length > 0 && (
            <PDFDownloadLink
              document={
                <RapportTablePDF
                  title="Alertes d'activité"
                  period={`Période : du ${formatDateFr(dateDebut)} au ${formatDateFr(dateFin)}`}
                  columns={pdfColumns}
                  rows={pdfRows}
                  stats={stats ? [
                    { label: 'Total alertes', value: String(stats.total_alertes) },
                    { label: 'Nouveaux', value: String(stats.nouveaux) },
                    { label: 'Vus', value: String(stats.vus) },
                    { label: 'Résolus', value: String(stats.resolus) },
                  ] : undefined}
                />
              }
              fileName="alertes-activite.pdf"
            >
              {({ loading: pdfLoading }) => (
                <Button variant="outline" disabled={pdfLoading} className="border-gray-300 text-gray-700 hover:bg-gray-50">
                  <Download className="w-4 h-4 mr-1.5" />
                  {pdfLoading ? 'Génération...' : 'PDF'}
                </Button>
              )}
            </PDFDownloadLink>
          )}
          <Button variant="outline" onClick={handleGenerer} className="border-gray-300 text-gray-700 hover:bg-gray-50">
            <RefreshCw className={cn('h-4 w-4 mr-2', loading && 'animate-spin')} />
            Actualiser
          </Button>
        </div>
      </div>

      <Card className="border-0 shadow-sm">
        <CardContent className="p-5">
          <div className="flex flex-col sm:flex-row sm:items-end gap-4">
            <div>
              <label className="flex items-center gap-1.5 text-sm font-semibold text-gray-700 mb-1.5">
                <Calendar className="w-4 h-4 text-gray-400" />
                Intervalle de dates
              </label>
              <div className="flex flex-col sm:flex-row sm:items-center gap-3">
                <div className="flex items-center gap-2">
                  <span className="text-sm text-gray-600 font-medium">du</span>
                  <Input type="date" value={dateDebut} onChange={(e) => setDateDebut(e.target.value)} className="h-11 border-gray-200 shadow-sm w-44" />
                </div>
                <div className="flex items-center gap-2">
                  <span className="text-sm text-gray-600 font-medium">au</span>
                  <Input type="date" value={dateFin} onChange={(e) => setDateFin(e.target.value)} className="h-11 border-gray-200 shadow-sm w-44" />
                </div>
              </div>
            </div>
            <Button onClick={handleGenerer} disabled={loading} className="h-11 px-6 bg-royal-700 hover:bg-royal-800 text-white shadow-sm font-medium">
              Rechercher
            </Button>
          </div>
        </CardContent>
      </Card>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        {statCards.map((c) => (
          <Card key={c.title} className="border-0 shadow-sm">
            <CardContent className="p-5">
              <div className="flex items-center gap-3">
                <div className={cn('p-2.5 rounded-lg', c.color)}>
                  <c.icon className={cn('w-5 h-5', c.iconColor)} />
                </div>
                <div>
                  <p className="text-xs text-gray-500 font-medium">{c.title}</p>
                  <p className="text-xl font-bold text-gray-900">{c.value}</p>
                </div>
              </div>
            </CardContent>
          </Card>
        ))}
      </div>

      <Card className="border-0 shadow-sm">
        <CardHeader className="pb-3">
          <CardTitle className="text-lg font-semibold">Jours sans mouvement de stock</CardTitle>
        </CardHeader>
        <CardContent>
          {loading ? (
            <div className="overflow-x-auto rounded-lg border border-gray-200">
              <Table>
                <TableHeader className="bg-gray-50">
                  <TableRow>
                    {Array.from({ length: 6 }).map((_, i) => (
                      <TableHead key={i} className="font-semibold text-gray-600">{''}</TableHead>
                    ))}
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {Array.from({ length: 5 }).map((_, i) => (
                    <TableRow key={i} className="animate-pulse">
                      {Array.from({ length: 6 }).map((_, j) => (
                        <TableCell key={j}><div className="h-5 bg-gray-200 rounded" style={{ width: `${50 + j * 15}px` }} /></TableCell>
                      ))}
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>
          ) : items.length === 0 ? (
            <div className="text-center py-12 text-gray-500">
              <CheckCircle2 className="w-12 h-12 mx-auto text-emerald-300 mb-3" />
              <p className="text-lg font-medium text-gray-700">Aucune alerte</p>
              <p className="text-sm mt-1">Chaque jour de la période a eu au moins un mouvement de stock</p>
            </div>
          ) : (
            <div className="overflow-x-auto rounded-lg border border-gray-200">
              <Table>
                <TableHeader className="bg-gray-50">
                  <TableRow>
                    <TableHead className="font-semibold text-gray-600">Date</TableHead>
                    <TableHead className="text-right font-semibold text-gray-600">Entrées</TableHead>
                    <TableHead className="text-right font-semibold text-gray-600">Sorties</TableHead>
                    <TableHead className="text-right font-semibold text-gray-600">Mouvements</TableHead>
                    <TableHead className="font-semibold text-gray-600">Statut</TableHead>
                    <TableHead className="text-right font-semibold text-gray-600">Actions</TableHead>
                  </TableRow>
                </TableHeader>
                <TableBody>
                  {items.map((a, i) => {
                    const cfg = STATUT_CONFIG[a.statut] ?? STATUT_CONFIG.NOUVEAU;
                    return (
                      <TableRow key={a.id} className={cn('transition-colors hover:bg-amber-50/40', i % 2 === 0 ? 'bg-white' : 'bg-gray-50/50')}>
                        <TableCell className="font-mono text-sm font-medium text-royal-700">{formatDateFr(a.date_activite)}</TableCell>
                        <TableCell className="text-right font-mono text-sm text-gray-600">{a.nb_entrees}</TableCell>
                        <TableCell className="text-right font-mono text-sm text-gray-600">{a.nb_sorties}</TableCell>
                        <TableCell className="text-right font-mono text-sm text-gray-600">{a.nb_mouvements}</TableCell>
                        <TableCell>
                          <span className={cn('inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium border', cfg.className)}>
                            {cfg.label}
                          </span>
                        </TableCell>
                        <TableCell>
                          <div className="flex items-center justify-end gap-1.5">
                            {a.statut === 'NOUVEAU' && (
                              <Button variant="outline" size="sm" disabled={updatingId === a.id} onClick={() => handleUpdateStatut(a.id, 'VU')} className="h-8 text-xs border-gray-300 text-gray-700 hover:bg-blue-50">
                                <Eye className="w-3.5 h-3.5 mr-1" /> Vu
                              </Button>
                            )}
                            {a.statut !== 'RESOLU' && (
                              <Button variant="outline" size="sm" disabled={updatingId === a.id} onClick={() => handleUpdateStatut(a.id, 'RESOLU')} className="h-8 text-xs border-gray-300 text-emerald-700 hover:bg-emerald-50">
                                <CheckCircle2 className="w-3.5 h-3.5 mr-1" /> Résolu
                              </Button>
                            )}
                            {a.statut === 'RESOLU' && <span className="text-xs text-gray-400">—</span>}
                          </div>
                        </TableCell>
                      </TableRow>
                    );
                  })}
                </TableBody>
              </Table>
            </div>
          )}
          <DataTablePagination
            currentPage={currentPage}
            lastPage={lastPage}
            pageSize={pageSize}
            total={total}
            onPageChange={setCurrentPage}
            onPageSizeChange={(s) => { setPageSize(s); setCurrentPage(1); }}
          />
        </CardContent>
      </Card>
    </div>
  );
}
