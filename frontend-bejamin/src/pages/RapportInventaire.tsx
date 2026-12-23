import { useCallback, useEffect, useMemo, useState } from 'react';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Textarea } from '../components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/card';
import { Badge } from '../components/ui/badge';
import { Modal } from '../components/ui/modal';
import {
  Table, TableBody, TableCell, TableHead, TableHeader, TableRow,
} from '../components/ui/table';
import {
  Select, SelectContent, SelectItem, SelectTrigger, SelectValue,
} from '../components/ui/select';
import { useToast } from '../hooks/useToast';
import { useAuthStore } from '../store/authStore';
import { isAdminRole } from '../hooks/useIsAdmin';
import { periodeInventaireService } from '../services/periode-inventaire';
import { inventaireService } from '../services/inventaire';
import type { PeriodeInventaire, Inventaire, InventaireResume } from '../types/validation';
import { PDFDownloadLink } from '@react-pdf/renderer';
import { RapportInventairePDF } from '../components/pdf/RapportInventairePDF';
import { PVInventairePDF } from '../components/pdf/PVInventairePDF';
import {
  RefreshCw, FileText, ClipboardList, Loader2, Search, Pencil, TrendingUp,
  TrendingDown, Minus, CheckCircle2, Lock, ShieldCheck, Calendar, MapPin,
} from 'lucide-react';
import { cn } from '../lib/utils';
import { formatNumber } from '../lib/format';

function formatDateFr(value?: string | null): string {
  if (!value) return '-';
  const part = value.split('T')[0];
  const [y, m, d] = part.split('-');
  return y && m && d ? `${d}/${m}/${y}` : value;
}

function ecartLabel(val: number): string {
  return `${val > 0 ? '+' : ''}${formatNumber(val)}`;
}

export function RapportInventaire() {
  const authUser = useAuthStore(s => s.user);
  const isAdmin = isAdminRole(authUser?.role?.nom);

  if (!isAdmin) {
    return (
      <div className="flex items-center justify-center py-20">
        <Card className="border-red-200 shadow-sm max-w-md w-full">
          <CardContent className="p-8 text-center">
            <Lock className="w-12 h-12 mx-auto text-red-400 mb-4" />
            <h2 className="text-xl font-bold text-gray-900">Accès réservé à l'administration</h2>
            <p className="text-sm text-gray-500 mt-2">
              Le rapport d'inventaire et le procès-verbal sont réservés aux administrateurs.
            </p>
          </CardContent>
        </Card>
      </div>
    );
  }

  return <RapportInventaireAdmin />;
}

function RapportInventaireAdmin() {
  const { toast } = useToast();

  const [periodes, setPeriodes] = useState<PeriodeInventaire[]>([]);
  const [selectedPeriodeId, setSelectedPeriodeId] = useState('');
  const [inventaires, setInventaires] = useState<Inventaire[]>([]);
  const [resume, setResume] = useState<InventaireResume | null>(null);
  const [loading, setLoading] = useState(true);
  const [loadingPeriodes, setLoadingPeriodes] = useState(true);
  const [search, setSearch] = useState('');

  const [editTarget, setEditTarget] = useState<Inventaire | null>(null);
  const [editPhysique, setEditPhysique] = useState('');
  const [editCommentaire, setEditCommentaire] = useState('');
  const [savingEdit, setSavingEdit] = useState(false);

  const selectedPeriode = useMemo(
    () => periodes.find(p => String(p.id) === selectedPeriodeId) ?? null,
    [periodes, selectedPeriodeId]
  );

  const fetchPeriodes = useCallback(async () => {
    setLoadingPeriodes(true);
    try {
      const res = await periodeInventaireService.list({ per_page: '500', sort_by: 'id', sort_order: 'desc' });
      if (res.success) {
        setPeriodes(res.data.data);
        setSelectedPeriodeId(prev => {
          if (prev && res.data.data.some(p => String(p.id) === prev)) return prev;
          const enCours = res.data.data.find(p => p.statut === 'EN_COURS');
          return enCours ? String(enCours.id) : (res.data.data[0] ? String(res.data.data[0].id) : '');
        });
      }
    } catch {
      //
    } finally {
      setLoadingPeriodes(false);
    }
  }, []);

  useEffect(() => { fetchPeriodes(); }, [fetchPeriodes]);

  const fetchData = useCallback(async () => {
    if (!selectedPeriodeId) {
      setInventaires([]);
      setResume(null);
      setLoading(false);
      return;
    }
    setLoading(true);
    try {
      const [listRes, resumeRes] = await Promise.all([
        inventaireService.list({ periode_id: selectedPeriodeId, per_page: '5000' }),
        inventaireService.resume(Number(selectedPeriodeId)),
      ]);
      if (listRes.success) setInventaires(listRes.data.data);
      if (resumeRes.success) setResume(resumeRes.data);
    } catch (err: unknown) {
      toast((err as { message?: string }).message || 'Erreur lors du chargement du rapport', 'error');
    } finally {
      setLoading(false);
    }
  }, [selectedPeriodeId, toast]);

  useEffect(() => { fetchData(); }, [fetchData]);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return inventaires;
    return inventaires.filter(inv => {
      const nom = inv.produit?.nom?.toLowerCase() || '';
      const code = inv.produit?.code_article?.toLowerCase() || '';
      return nom.includes(q) || code.includes(q);
    });
  }, [inventaires, search]);

  const totalTheorique = resume?.total_theorique ?? inventaires.reduce((s, i) => s + (i.stock_theorique || 0), 0);
  const totalPhysique = resume?.total_physique ?? inventaires.reduce((s, i) => s + (i.stock_physique_compte || 0), 0);
  const totalEcart = resume?.total_ecart ?? inventaires.reduce((s, i) => s + (i.ecart || 0), 0);
  const ecartsPositifs = resume?.ecarts_positifs ?? inventaires.filter(i => (i.ecart || 0) > 0).length;
  const ecartsNegatifs = resume?.ecarts_negatifs ?? inventaires.filter(i => (i.ecart || 0) < 0).length;
  const sansEcart = resume?.sans_ecart ?? inventaires.filter(i => (i.ecart || 0) === 0).length;

  const openEdit = (inv: Inventaire) => {
    setEditTarget(inv);
    setEditPhysique(String(inv.stock_physique_compte ?? ''));
    setEditCommentaire(inv.commentaire || '');
  };

  const handleSaveEdit = async () => {
    if (!editTarget) return;
    const val = Number(editPhysique);
    if (!Number.isFinite(val) || val < 0) {
      toast('Quantité physique invalide', 'error');
      return;
    }
    setSavingEdit(true);
    try {
      const res = await inventaireService.update(editTarget.id, {
        stock_physique_compte: val,
        commentaire: editCommentaire,
      });
      toast(res.message || 'Inventaire mis à jour', 'success');
      setEditTarget(null);
      await fetchData();
    } catch (err: unknown) {
      toast((err as { message?: string }).message || 'Erreur lors de la modification', 'error');
    } finally {
      setSavingEdit(false);
    }
  };

  const safeName = (selectedPeriode?.libelle || 'inventaire').replace(/\s+/g, '-');

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-indigo-100 flex items-center justify-center">
            <ShieldCheck className="w-5 h-5 text-indigo-700" />
          </div>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">Rapport d'inventaire</h1>
            <p className="text-sm text-gray-500 mt-0.5">
              Contrôle des écarts, impression du rapport et du PV, correction des inventaires clôturés.
            </p>
          </div>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="outline" onClick={() => { fetchPeriodes(); fetchData(); }} className="border-gray-300 text-gray-700 hover:bg-gray-50" title="Actualiser">
            <RefreshCw className={cn('h-4 w-4 mr-2', (loading || loadingPeriodes) && 'animate-spin')} />
            Actualiser
          </Button>
          {selectedPeriode && inventaires.length > 0 && (
            <>
              <PDFDownloadLink
                document={<RapportInventairePDF periode={selectedPeriode} data={inventaires} resume={resume} />}
                fileName={`Rapport-Inventaire_${safeName}.pdf`}
              >
                {({ loading: pdfLoading }) => (
                  <Button variant="outline" size="sm" disabled={pdfLoading} className="border-royal-200 text-royal-700 hover:bg-royal-50">
                    {pdfLoading ? <Loader2 className="w-4 h-4 mr-1.5 animate-spin" /> : <FileText className="w-4 h-4 mr-1.5" />}
                    Rapport PDF
                  </Button>
                )}
              </PDFDownloadLink>
              <PDFDownloadLink
                document={<PVInventairePDF periode={selectedPeriode} data={inventaires} />}
                fileName={`PV-Inventaire_${safeName}.pdf`}
              >
                {({ loading: pdfLoading }) => (
                  <Button variant="outline" size="sm" disabled={pdfLoading} className="border-amber-300 text-amber-700 hover:bg-amber-50">
                    {pdfLoading ? <Loader2 className="w-4 h-4 mr-1.5 animate-spin" /> : <ClipboardList className="w-4 h-4 mr-1.5" />}
                    PV PDF
                  </Button>
                )}
              </PDFDownloadLink>
            </>
          )}
        </div>
      </div>

      <Card className="border border-gray-200 shadow-sm">
        <CardContent className="p-5">
          <div className="flex flex-col sm:flex-row sm:items-center gap-4">
            <div className="flex items-center gap-3 w-full sm:w-auto">
              <Calendar className="w-4 h-4 text-gray-400" />
              <Select value={selectedPeriodeId} onValueChange={setSelectedPeriodeId} disabled={loadingPeriodes || periodes.length === 0}>
                <SelectTrigger className="w-full sm:w-96 h-10 bg-white border-gray-200">
                  <SelectValue placeholder="Sélectionnez une période d'inventaire" />
                </SelectTrigger>
                <SelectContent>
                  {periodes.length === 0 ? (
                    <SelectItem value="_none" disabled>Aucune période d'inventaire</SelectItem>
                  ) : (
                    periodes.map(p => (
                      <SelectItem key={p.id} value={String(p.id)}>
                        {p.libelle} — {p.magasin?.nom || `Magasin #${p.id_magasin}`} ({p.statut === 'CLOTURE' ? 'Clôturé' : p.statut === 'EN_COURS' ? 'En cours' : p.statut})
                      </SelectItem>
                    ))
                  )}
                </SelectContent>
              </Select>
            </div>
            {selectedPeriode && (
              <Badge variant={selectedPeriode.statut === 'CLOTURE' ? 'success' : selectedPeriode.statut === 'EN_COURS' ? 'warning' : 'secondary'}>
                {selectedPeriode.statut === 'CLOTURE' ? 'Clôturé' : selectedPeriode.statut === 'EN_COURS' ? 'En cours' : selectedPeriode.statut}
              </Badge>
            )}
          </div>
          {selectedPeriode && (
            <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-gray-600">
              <span className="inline-flex items-center gap-1.5">
                <MapPin className="w-4 h-4 text-gray-400" />
                <span className="font-medium text-gray-800">{selectedPeriode.magasin?.nom || '-'}</span>
              </span>
              <span>Du {formatDateFr(selectedPeriode.date_debut)} au {formatDateFr(selectedPeriode.date_fin)}</span>
              {selectedPeriode.description && <span className="text-gray-500">{selectedPeriode.description}</span>}
            </div>
          )}
        </CardContent>
      </Card>

      {!selectedPeriode ? (
        <Card className="border border-gray-200 shadow-sm">
          <CardContent className="py-14 text-center text-gray-500">
            <ClipboardList className="w-12 h-12 mx-auto text-gray-300 mb-3" />
            <p className="text-lg font-medium text-gray-700">Sélectionnez une période d'inventaire</p>
          </CardContent>
        </Card>
      ) : (
        <>
          <div className="grid grid-cols-2 lg:grid-cols-6 gap-4">
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Produits</p>
                <p className="text-xl font-bold text-gray-900">{inventaires.length}</p>
              </CardContent>
            </Card>
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Stock théorique</p>
                <p className="text-xl font-bold text-blue-700">{formatNumber(totalTheorique)}</p>
              </CardContent>
            </Card>
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Stock physique</p>
                <p className="text-xl font-bold text-emerald-700">{formatNumber(totalPhysique)}</p>
              </CardContent>
            </Card>
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Écart total</p>
                <p className={cn('text-xl font-bold', totalEcart > 0 ? 'text-emerald-700' : totalEcart < 0 ? 'text-red-600' : 'text-gray-700')}>
                  {ecartLabel(totalEcart)}
                </p>
              </CardContent>
            </Card>
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Excédents / Manquants</p>
                <p className="text-xl font-bold text-gray-900">
                  <span className="text-emerald-600">{ecartsPositifs}</span>
                  <span className="text-gray-300 mx-1">/</span>
                  <span className="text-red-600">{ecartsNegatifs}</span>
                </p>
              </CardContent>
            </Card>
            <Card className="border border-gray-200 shadow-sm">
              <CardContent className="p-4">
                <p className="text-xs text-gray-500">Sans écart</p>
                <p className="text-xl font-bold text-gray-900">{sansEcart}</p>
              </CardContent>
            </Card>
          </div>

          <Card className="border border-gray-200 shadow-sm overflow-hidden">
            <CardHeader className="pb-3 border-b border-gray-100">
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <CardTitle className="text-lg font-semibold text-gray-800 flex items-center gap-2">
                  <ClipboardList className="w-5 h-5 text-royal-700" />
                  Détail de l'inventaire — {selectedPeriode.libelle}
                </CardTitle>
                <div className="relative w-full sm:w-72">
                  <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
                  <Input
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                    placeholder="Rechercher un produit..."
                    className="pl-9 h-9 border-gray-200"
                  />
                </div>
              </div>
            </CardHeader>
            <CardContent className="p-5">
              {loading ? (
                <div className="flex flex-col items-center justify-center py-12 text-gray-500">
                  <Loader2 className="w-8 h-8 animate-spin text-royal-700 mb-3" />
                  <p className="text-sm">Chargement du rapport...</p>
                </div>
              ) : filtered.length === 0 ? (
                <div className="py-12 text-center text-gray-500">
                  <ClipboardList className="w-12 h-12 mx-auto text-gray-300 mb-3" />
                  <p className="text-lg font-medium text-gray-700">Aucun inventaire saisi</p>
                  <p className="text-sm mt-1">Aucun comptage pour cette période</p>
                </div>
              ) : (
                <div className="rounded-lg border border-gray-200 overflow-hidden">
                  <div className="max-h-[560px] overflow-y-auto">
                    <Table>
                      <TableHeader className="bg-gray-50 sticky top-0 z-10">
                        <TableRow>
                          <TableHead className="font-semibold text-gray-600">Produit</TableHead>
                          <TableHead className="font-semibold text-gray-600">Code article</TableHead>
                          <TableHead className="font-semibold text-gray-600">Magasin</TableHead>
                          <TableHead className="text-right font-semibold text-gray-600">Stock théorique</TableHead>
                          <TableHead className="text-right font-semibold text-gray-600">Stock physique</TableHead>
                          <TableHead className="text-center font-semibold text-gray-600">Écart</TableHead>
                          <TableHead className="text-center font-semibold text-gray-600">Écart (saisie)</TableHead>
                          <TableHead className="font-semibold text-gray-600">Observation</TableHead>
                          <TableHead className="text-center font-semibold text-gray-600">Action</TableHead>
                        </TableRow>
                      </TableHeader>
                      <TableBody>
                        {filtered.map((inv) => {
                          const ecart = inv.ecart ?? 0;
                          return (
                            <TableRow key={inv.id} className="hover:bg-royal-50/40">
                              <TableCell className="font-medium text-gray-900">{inv.produit?.nom || '-'}</TableCell>
                              <TableCell className="font-mono text-xs text-gray-600">{inv.produit?.code_article || '-'}</TableCell>
                              <TableCell className="text-sm text-gray-600">{inv.magasin?.nom || '-'}</TableCell>
                              <TableCell className="text-right font-mono text-sm text-gray-600">{formatNumber(inv.stock_theorique ?? 0)}</TableCell>
                              <TableCell className="text-right font-mono text-sm text-gray-900 font-medium">{formatNumber(inv.stock_physique_compte ?? 0)}</TableCell>
                              <TableCell className="text-center">
                                <span className={cn(
                                  'inline-flex items-center gap-1 font-mono text-sm font-semibold',
                                  ecart > 0 ? 'text-emerald-600' : ecart < 0 ? 'text-red-600' : 'text-gray-400',
                                )}>
                                  {ecart > 0 ? <TrendingUp className="w-3.5 h-3.5" /> : ecart < 0 ? <TrendingDown className="w-3.5 h-3.5" /> : <Minus className="w-3.5 h-3.5" />}
                                  {ecartLabel(ecart)}
                                </span>
                              </TableCell>
                              <TableCell className="text-center font-mono text-sm text-gray-500">
                                {ecartLabel(inv.ecart_saisie ?? ecart)}
                              </TableCell>
                              <TableCell className="text-sm text-gray-500 max-w-[200px] truncate">{inv.commentaire || '-'}</TableCell>
                              <TableCell className="text-center">
                                <Button
                                  variant="ghost"
                                  size="sm"
                                  onClick={() => openEdit(inv)}
                                  className="h-8 w-8 p-0 text-blue-600 hover:text-blue-700 hover:bg-blue-50 rounded-lg"
                                  title="Modifier l'inventaire"
                                >
                                  <Pencil className="w-4 h-4" />
                                </Button>
                              </TableCell>
                            </TableRow>
                          );
                        })}
                      </TableBody>
                    </Table>
                  </div>
                </div>
              )}
            </CardContent>
          </Card>
        </>
      )}

      <Modal
        isOpen={!!editTarget}
        onClose={() => setEditTarget(null)}
        title="Modifier un comptage d'inventaire"
        description={editTarget?.produit?.nom || ''}
        maxWidth="md"
      >
        {editTarget && (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 text-sm">
              <div className="rounded-lg bg-gray-50 border border-gray-200 p-3">
                <p className="text-xs text-gray-500">Stock théorique</p>
                <p className="font-mono font-bold text-gray-900">{formatNumber(editTarget.stock_theorique ?? 0)}</p>
              </div>
              <div className="rounded-lg bg-gray-50 border border-gray-200 p-3">
                <p className="text-xs text-gray-500">Ancien stock physique</p>
                <p className="font-mono font-bold text-gray-900">{formatNumber(editTarget.stock_physique_compte ?? 0)}</p>
              </div>
            </div>
            <div>
              <Label className="text-sm font-medium text-gray-700">Nouveau stock physique *</Label>
              <Input
                type="number"
                step="0.001"
                min="0"
                value={editPhysique}
                onChange={(e) => setEditPhysique(e.target.value)}
                className="mt-1.5 h-10 border-gray-200 text-right"
              />
            </div>
            <div>
              <Label className="text-sm font-medium text-gray-700">Observation</Label>
              <Textarea
                value={editCommentaire}
                onChange={(e) => setEditCommentaire(e.target.value)}
                rows={3}
                className="mt-1.5 border-gray-200"
                placeholder="Optionnel"
              />
            </div>
            <div className="flex justify-end gap-3 pt-2">
              <Button variant="outline" onClick={() => setEditTarget(null)} disabled={savingEdit}>
                Annuler
              </Button>
              <Button onClick={handleSaveEdit} disabled={savingEdit} className="bg-royal-700 hover:bg-royal-800 text-white">
                {savingEdit ? <Loader2 className="w-4 h-4 mr-2 animate-spin" /> : <CheckCircle2 className="w-4 h-4 mr-2" />}
                Enregistrer
              </Button>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
