import { useCallback, useEffect, useMemo, useState } from 'react';
import { Button } from '../components/ui/button';
import { Input } from '../components/ui/input';
import { Label } from '../components/ui/label';
import { Textarea } from '../components/ui/textarea';
import { Card, CardContent, CardHeader, CardTitle } from '../components/ui/card';
import { Badge } from '../components/ui/badge';
import { ConfirmModal } from '../components/ui/confirm-modal';
import { SlidePanel } from '../components/ui/SlidePanel';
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
import { bonCommandeService } from '../services/bon-commande';
import type { PeriodeInventaire, Inventaire } from '../types/validation';
import {
  Plus, Search, RefreshCw, Calendar, MapPin, ClipboardList, Save, Loader2,
  Package, CheckCircle2, Filter, ShieldCheck,
} from 'lucide-react';
import { cn } from '../lib/utils';
import { formatNumber } from '../lib/format';

type ProduitLigne = {
  id_produit: number;
  nom: string;
  code_article: string;
  categorie: string;
  stock_theorique?: number;
};

function formatDateFr(value?: string | null): string {
  if (!value) return '-';
  const part = value.split('T')[0];
  const [y, m, d] = part.split('-');
  return y && m && d ? `${d}/${m}/${y}` : value;
}

export function InventaireAudit() {
  const { toast } = useToast();
  const authUser = useAuthStore(s => s.user);
  const isAdmin = isAdminRole(authUser?.role?.nom);
  const permissions = authUser?.permissions ?? [];
  const canCreatePeriode = isAdmin || permissions.includes('config:periode_inventaire:create');
  const canSaisir = isAdmin
    || permissions.includes('config:inventaire:create')
    || permissions.includes('config:inventaire:update');
  // La validation/clôture est réservée à l'utilisateur en charge de l'inventaire (pas admin)
  const canValider = !isAdmin && permissions.includes('config:inventaire:update');

  const [periodes, setPeriodes] = useState<PeriodeInventaire[]>([]);
  const [loadingPeriodes, setLoadingPeriodes] = useState(true);
  const [selectedPeriodeId, setSelectedPeriodeId] = useState('');

  const [produits, setProduits] = useState<ProduitLigne[]>([]);
  const [existingMap, setExistingMap] = useState<Record<string, Inventaire>>({});
  const [physiqueMap, setPhysiqueMap] = useState<Record<string, string>>({});
  const [commentaireMap, setCommentaireMap] = useState<Record<string, string>>({});
  const [loadingSaisie, setLoadingSaisie] = useState(false);
  const [saving, setSaving] = useState(false);
  const [search, setSearch] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [confirmValidateOpen, setConfirmValidateOpen] = useState(false);
  const [validating, setValidating] = useState(false);
  const [magasins, setMagasins] = useState<{ id: number; nom: string }[]>([]);
  const [savingPeriode, setSavingPeriode] = useState(false);
  const [formErrors, setFormErrors] = useState<Record<string, string>>({});
  const [form, setForm] = useState({
    libelle: '',
    date_debut: '',
    date_fin: '',
    id_magasin: '',
    description: '',
  });

  const fetchPeriodes = useCallback(async () => {
    setLoadingPeriodes(true);
    try {
      const res = await periodeInventaireService.list({ per_page: '200', sort_by: 'id', sort_order: 'desc' });
      if (res.success) {
        setPeriodes(res.data.data);
        setSelectedPeriodeId(prev => {
          if (prev && res.data.data.some(p => String(p.id) === prev && p.statut === 'EN_COURS')) return prev;
          const first = res.data.data.find(p => p.statut === 'EN_COURS');
          return first ? String(first.id) : '';
        });
      }
    } catch {
      //
    } finally {
      setLoadingPeriodes(false);
    }
  }, []);

  useEffect(() => { fetchPeriodes(); }, [fetchPeriodes]);

  useEffect(() => {
    if (!modalOpen) return;
    bonCommandeService.getMagasins()
      .then(res => { if (res.success) setMagasins(res.data.data); })
      .catch(() => {});
  }, [modalOpen]);

  const selectedPeriode = useMemo(
    () => periodes.find(p => String(p.id) === selectedPeriodeId) ?? null,
    [periodes, selectedPeriodeId]
  );

  const fetchSaisie = useCallback(async () => {
    if (!selectedPeriode) {
      setProduits([]);
      setExistingMap({});
      setPhysiqueMap({});
      setCommentaireMap({});
      return;
    }
    setLoadingSaisie(true);
    try {
      const [prodRes, invRes] = await Promise.all([
        inventaireService.theorique(Number(selectedPeriode.id_magasin)),
        inventaireService.list({ periode_id: String(selectedPeriode.id), per_page: '5000' }),
      ]);
      if (prodRes.success) setProduits(prodRes.data);

      const map: Record<string, Inventaire> = {};
      const phys: Record<string, string> = {};
      const comm: Record<string, string> = {};
      if (invRes.success) {
        for (const inv of invRes.data.data) {
          const key = String(inv.id_produit);
          map[key] = inv;
          phys[key] = String(inv.stock_physique_compte ?? '');
          comm[key] = inv.commentaire || '';
        }
      }
      setExistingMap(map);
      setPhysiqueMap(phys);
      setCommentaireMap(comm);
    } catch {
      //
    } finally {
      setLoadingSaisie(false);
    }
  }, [selectedPeriode]);

  useEffect(() => { fetchSaisie(); }, [fetchSaisie]);

  const periodesEnCours = useMemo(() => periodes.filter(p => p.statut === 'EN_COURS'), [periodes]);

  const produitsFiltres = useMemo(() => {
    const q = search.trim().toLowerCase();
    if (!q) return produits;
    return produits.filter(p =>
      p.nom.toLowerCase().includes(q)
      || p.code_article.toLowerCase().includes(q)
      || (p.categorie || '').toLowerCase().includes(q)
    );
  }, [produits, search]);

  const dejaSaisisCount = Object.keys(existingMap).length;

  const openCreate = () => {
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);
    setForm({
      libelle: '',
      date_debut: new Date().toISOString().slice(0, 10),
      date_fin: tomorrow.toISOString().slice(0, 10),
      id_magasin: '',
      description: '',
    });
    setFormErrors({});
    setModalOpen(true);
  };

  const handleCreatePeriode = async (e: React.FormEvent) => {
    e.preventDefault();
    setFormErrors({});
    setSavingPeriode(true);
    try {
      const res = await periodeInventaireService.create(form);
      toast('Période d\'inventaire créée. Vous pouvez saisir les quantités physiques.', 'success');
      setModalOpen(false);
      await fetchPeriodes();
      if (res.success && res.data?.id) setSelectedPeriodeId(String(res.data.id));
    } catch (err: unknown) {
      const error = err as { message?: string; errors?: Record<string, string[]> };
      if (error.errors) {
        const flat: Record<string, string> = {};
        for (const [k, msgs] of Object.entries(error.errors)) flat[k] = msgs[0];
        setFormErrors(flat);
      }
      toast(error.message || 'Erreur lors de la création de la période', 'error');
    } finally {
      setSavingPeriode(false);
    }
  };

  const handleValiderCloturer = async () => {
    if (!selectedPeriode) return;
    setValidating(true);
    try {
      const res = await inventaireService.validerEtCloturer(selectedPeriode.id);
      toast(res.message || 'Inventaire validé et clôturé avec succès', 'success');
      setConfirmValidateOpen(false);
      await fetchPeriodes();
    } catch (err: unknown) {
      toast((err as { message?: string }).message || 'Erreur lors de la validation et clôture', 'error');
    } finally {
      setValidating(false);
    }
  };

  const handleSave = async () => {
    if (!selectedPeriode) return;
    if (!canSaisir) {
      toast('Permission non accordée pour saisir l\'inventaire', 'error');
      return;
    }

    const toCreate: Array<{ id_produit: number; stock_physique_compte: number; commentaire?: string }> = [];
    const toUpdate: Array<{ id: number; stock_physique_compte: number; commentaire: string }> = [];
    const invalides: string[] = [];

    for (const p of produits) {
      const key = String(p.id_produit);
      const raw = (physiqueMap[key] ?? '').trim();
      const existing = existingMap[key];
      if (raw === '') continue;

      const value = Number(raw);
      if (!Number.isFinite(value) || value < 0) {
        invalides.push(p.nom);
        continue;
      }
      const comment = (commentaireMap[key] ?? '').trim();

      if (existing) {
        if (Number(existing.stock_physique_compte) !== value || (existing.commentaire || '') !== comment) {
          toUpdate.push({ id: existing.id, stock_physique_compte: value, commentaire: comment });
        }
      } else {
        toCreate.push({
          id_produit: p.id_produit,
          stock_physique_compte: value,
          ...(comment ? { commentaire: comment } : {}),
        });
      }
    }

    if (invalides.length > 0) {
      toast(`Quantité invalide pour : ${invalides.slice(0, 3).join(', ')}`, 'error');
      return;
    }
    if (toCreate.length === 0 && toUpdate.length === 0) {
      toast('Aucune modification à enregistrer', 'success');
      return;
    }

    setSaving(true);
    try {
      let created = 0;
      if (toCreate.length > 0) {
        const res = await inventaireService.createMultiple({
          id_periode_inventaire: selectedPeriode.id,
          id_magasin: selectedPeriode.id_magasin,
          lignes: toCreate,
        });
        if (res.success) created = res.data?.cree ?? toCreate.length;
      }
      for (const upd of toUpdate) {
        await inventaireService.update(upd.id, {
          stock_physique_compte: upd.stock_physique_compte,
          commentaire: upd.commentaire,
        });
      }
      toast(`${created} quantité(s) ajoutée(s), ${toUpdate.length} modifiée(s)`, 'success');
      await fetchSaisie();
    } catch (err: unknown) {
      toast((err as { message?: string }).message || 'Erreur lors de l\'enregistrement', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div className="flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-royal-100 flex items-center justify-center">
            <ClipboardList className="w-5 h-5 text-royal-700" />
          </div>
          <div>
            <h1 className="text-2xl font-bold text-gray-900">Inventaire</h1>
            <p className="text-sm text-gray-500 mt-0.5">
              Définissez une période puis saisissez les quantités physiques comptées.
            </p>
          </div>
        </div>
        <div className="flex items-center gap-2">
          <Button variant="outline" onClick={() => { fetchPeriodes(); fetchSaisie(); }} className="border-gray-300 text-gray-700 hover:bg-gray-50" title="Actualiser">
            <RefreshCw className={cn('h-4 w-4 mr-2', (loadingPeriodes || loadingSaisie) && 'animate-spin')} />
            Actualiser
          </Button>
          {canCreatePeriode && (
            <Button onClick={openCreate} className="bg-royal-700 hover:bg-royal-800 text-white shadow-sm">
              <Plus className="h-4 w-4 mr-2" />
              Nouvelle période
            </Button>
          )}
          {selectedPeriode && selectedPeriode.statut === 'EN_COURS' && canValider && (
            <Button
              onClick={() => setConfirmValidateOpen(true)}
              disabled={validating || saving}
              className="bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm"
            >
              <ShieldCheck className="h-4 w-4 mr-2" />
              Valider et clôturer
            </Button>
          )}
        </div>
      </div>

      <Card className="border border-gray-200 shadow-sm overflow-hidden">
        <div className="h-1 bg-gradient-to-r from-royal-500 to-royal-700" />
        <CardContent className="p-5">
          <div className="flex flex-col sm:flex-row sm:items-center gap-4">
            <div className="flex items-center gap-3 w-full sm:w-auto">
              <Calendar className="w-4 h-4 text-gray-400" />
              <Select value={selectedPeriodeId} onValueChange={setSelectedPeriodeId} disabled={loadingPeriodes || periodesEnCours.length === 0}>
                <SelectTrigger className="w-full sm:w-96 h-10 bg-white border-gray-200">
                  <SelectValue placeholder="Sélectionnez une période d'inventaire en cours" />
                </SelectTrigger>
                <SelectContent>
                  {periodesEnCours.length === 0 ? (
                    <SelectItem value="_none" disabled>Aucune période en cours</SelectItem>
                  ) : (
                    periodesEnCours.map((p) => (
                      <SelectItem key={p.id} value={String(p.id)}>
                        {p.libelle} — {p.magasin?.nom || `Magasin #${p.id_magasin}`}
                      </SelectItem>
                    ))
                  )}
                </SelectContent>
              </Select>
            </div>
            {selectedPeriode && (
              <Badge variant="warning">En cours</Badge>
            )}
          </div>

          {selectedPeriode && (
            <div className="mt-4 flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-gray-600">
              <span className="inline-flex items-center gap-1.5">
                <MapPin className="w-4 h-4 text-gray-400" />
                <span className="font-medium text-gray-800">{selectedPeriode.magasin?.nom || '-'}</span>
              </span>
              <span className="inline-flex items-center gap-1.5">
                <Calendar className="w-4 h-4 text-gray-400" />
                Du {formatDateFr(selectedPeriode.date_debut)} au {formatDateFr(selectedPeriode.date_fin)}
              </span>
              {selectedPeriode.description && (
                <span className="text-gray-500">{selectedPeriode.description}</span>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      {!selectedPeriode ? (
        <Card className="border border-gray-200 shadow-sm">
          <CardContent className="py-14 text-center text-gray-500">
            <ClipboardList className="w-12 h-12 mx-auto text-gray-300 mb-3" />
            <p className="text-lg font-medium text-gray-700">Aucune période d'inventaire en cours</p>
            <p className="text-sm mt-1">
              {canCreatePeriode
                ? 'Cliquez sur « Nouvelle période » pour définir une période et commencer la saisie.'
                : 'Attendez qu\'une période d\'inventaire soit créée.'}
            </p>
          </CardContent>
        </Card>
      ) : (
        <Card className="border border-gray-200 shadow-sm overflow-hidden">
          <div className="h-1 bg-gradient-to-r from-emerald-500 to-emerald-700" />
          <CardHeader className="pb-3 border-b border-gray-100">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <CardTitle className="text-lg font-semibold text-gray-800 flex items-center gap-2">
                <Package className="w-5 h-5 text-emerald-600" />
                Quantités physiques — {selectedPeriode.libelle}
              </CardTitle>
              <div className="flex items-center gap-2 text-sm text-gray-500">
                <span>{dejaSaisisCount} / {produits.length} produit(s) saisi(s)</span>
              </div>
            </div>
          </CardHeader>
          <CardContent className="p-5 space-y-4">
            <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
              <div className="relative w-full sm:max-w-md">
                <Search className="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
                <Input
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Rechercher un produit (nom, code, catégorie)..."
                  className="pl-9 h-10 border-gray-200"
                />
              </div>
              <div className="flex items-center gap-2 text-xs text-gray-500">
                <Filter className="w-3.5 h-3.5" />
                {produitsFiltres.length} produit(s) affiché(s)
              </div>
            </div>

            <div className="rounded-lg border border-gray-200 overflow-hidden">
              <div className="max-h-[560px] overflow-y-auto">
                <Table>
                  <TableHeader className="bg-gray-50 sticky top-0 z-10">
                    <TableRow>
                      <TableHead className="font-semibold text-gray-600">Produit</TableHead>
                      {isAdmin && (
                        <TableHead className="text-right font-semibold text-gray-600 w-32">Stock théorique</TableHead>
                      )}
                      <TableHead className="text-right font-semibold text-gray-600 w-36">Stock physique *</TableHead>
                      <TableHead className="font-semibold text-gray-600 min-w-[180px]">Commentaire</TableHead>
                      <TableHead className="text-center font-semibold text-gray-600 w-28">État</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {loadingSaisie ? (
                      Array.from({ length: 8 }).map((_, i) => (
                        <TableRow key={i} className="animate-pulse">
                          <TableCell><div className="h-8 w-44 bg-gray-200 rounded" /></TableCell>
                          {isAdmin && <TableCell><div className="h-5 w-16 bg-gray-200 rounded ml-auto" /></TableCell>}
                          <TableCell><div className="h-9 w-28 bg-gray-200 rounded ml-auto" /></TableCell>
                          <TableCell><div className="h-9 w-full bg-gray-200 rounded" /></TableCell>
                          <TableCell><div className="h-5 w-16 bg-gray-200 rounded mx-auto" /></TableCell>
                        </TableRow>
                      ))
                    ) : produitsFiltres.length === 0 ? (
                      <TableRow>
                        <TableCell colSpan={isAdmin ? 5 : 4} className="text-center py-10 text-gray-400 text-sm">
                          Aucun produit trouvé
                        </TableCell>
                      </TableRow>
                    ) : (
                      produitsFiltres.map((p) => {
                        const key = String(p.id_produit);
                        const existing = existingMap[key];
                        return (
                          <TableRow key={p.id_produit} className={cn(
                            'transition-colors',
                            existing ? 'bg-emerald-50/40' : 'hover:bg-royal-50/30',
                          )}>
                            <TableCell>
                              <div className="flex items-center gap-2 flex-wrap">
                                <span className="font-medium text-gray-900 text-sm">{p.nom}</span>
                                {p.categorie && (
                                  <span className={cn(
                                    'inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold',
                                    p.categorie === 'Lessiviel'
                                      ? 'bg-sky-100 text-sky-700'
                                      : 'bg-emerald-100 text-emerald-700',
                                  )}>
                                    {p.categorie}
                                  </span>
                                )}
                              </div>
                              <div className="text-xs text-gray-400 font-mono">{p.code_article}</div>
                            </TableCell>
                            {isAdmin && (
                              <TableCell className="text-right font-mono text-sm text-gray-600">
                                {p.stock_theorique != null ? formatNumber(p.stock_theorique) : '-'}
                              </TableCell>
                            )}
                            <TableCell>
                              <Input
                                type="number"
                                step="0.001"
                                min="0"
                                value={physiqueMap[key] ?? ''}
                                onChange={(e) => setPhysiqueMap(m => ({ ...m, [key]: e.target.value }))}
                                placeholder="0"
                                disabled={!canSaisir || saving}
                                className="text-right h-9 border-gray-200 shadow-sm"
                              />
                            </TableCell>
                            <TableCell>
                              <Input
                                value={commentaireMap[key] ?? ''}
                                onChange={(e) => setCommentaireMap(m => ({ ...m, [key]: e.target.value }))}
                                placeholder="Optionnel"
                                disabled={!canSaisir || saving}
                                className="h-9 border-gray-200 shadow-sm"
                              />
                            </TableCell>
                            <TableCell className="text-center">
                              {existing ? (
                                <span className="inline-flex items-center gap-1 text-xs font-medium text-emerald-700">
                                  <CheckCircle2 className="w-3.5 h-3.5" />
                                  Enregistré
                                </span>
                              ) : (
                                <span className="text-xs text-gray-400">À saisir</span>
                              )}
                            </TableCell>
                          </TableRow>
                        );
                      })
                    )}
                  </TableBody>
                </Table>
              </div>
            </div>

            {canSaisir && (
              <div className="flex justify-end">
                <Button
                  type="button"
                  onClick={handleSave}
                  disabled={saving || loadingSaisie}
                  className="bg-emerald-600 hover:bg-emerald-700 text-white h-11 px-6 shadow-sm"
                >
                  {saving ? <Loader2 className="w-4 h-4 mr-2 animate-spin" /> : <Save className="w-4 h-4 mr-2" />}
                  {saving ? 'Enregistrement...' : 'Enregistrer les quantités'}
                </Button>
              </div>
            )}
          </CardContent>
        </Card>
      )}

      <ConfirmModal
        isOpen={confirmValidateOpen}
        onClose={() => setConfirmValidateOpen(false)}
        onConfirm={handleValiderCloturer}
        title="Valider et clôturer l'inventaire"
        message={`Décision complexe : le stock physique compté va remplacer le stock théorique, les ajustements seront appliqués sur les lots et la période « ${selectedPeriode?.libelle || ''} » sera définitivement clôturée. Cette opération est irréversible. Confirmer ?`}
        confirmLabel="Valider et clôturer"
        variant="warning"
        loading={validating}
      />

      <SlidePanel
        isOpen={modalOpen}
        onClose={() => setModalOpen(false)}
        title="Nouvelle période d'inventaire"
        width="lg"
      >
        <form onSubmit={handleCreatePeriode} className="space-y-5">
          <p className="text-sm text-white/60">
            Définissez la période et le magasin concernés par l'inventaire.
          </p>

          <div>
            <Label className="text-sm font-medium text-white/80">Libellé *</Label>
            <Input
              value={form.libelle}
              onChange={(e) => setForm(f => ({ ...f, libelle: e.target.value }))}
              placeholder="Ex : Inventaire décembre 2026"
              className={cn(
                'mt-1.5 h-11 bg-royal-700 text-white placeholder:text-white/40 border-royal-600 focus:border-royal-500 focus:ring-royal-500',
                formErrors.libelle && 'border-red-400',
              )}
            />
            {formErrors.libelle && <p className="text-xs text-red-400 mt-1">{formErrors.libelle}</p>}
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <Label className="text-sm font-medium text-white/80">Date début *</Label>
              <Input
                type="date"
                value={form.date_debut}
                onChange={(e) => setForm(f => ({ ...f, date_debut: e.target.value }))}
                className={cn(
                  'mt-1.5 h-11 bg-royal-700 text-white border-royal-600 focus:border-royal-500 focus:ring-royal-500',
                  formErrors.date_debut && 'border-red-400',
                )}
              />
              {formErrors.date_debut && <p className="text-xs text-red-400 mt-1">{formErrors.date_debut}</p>}
            </div>
            <div>
              <Label className="text-sm font-medium text-white/80">Date fin *</Label>
              <Input
                type="date"
                value={form.date_fin}
                onChange={(e) => setForm(f => ({ ...f, date_fin: e.target.value }))}
                className={cn(
                  'mt-1.5 h-11 bg-royal-700 text-white border-royal-600 focus:border-royal-500 focus:ring-royal-500',
                  formErrors.date_fin && 'border-red-400',
                )}
              />
              {formErrors.date_fin && <p className="text-xs text-red-400 mt-1">{formErrors.date_fin}</p>}
            </div>
          </div>

          <div>
            <Label className="text-sm font-medium text-white/80">Magasin *</Label>
            <Select value={form.id_magasin} onValueChange={(v) => setForm(f => ({ ...f, id_magasin: v }))}>
              <SelectTrigger className={cn(
                'mt-1.5 h-11 bg-royal-700 text-white border-royal-600 focus:border-royal-500 focus:ring-royal-500',
                formErrors.id_magasin && 'border-red-400',
              )}>
                <SelectValue placeholder="Sélectionnez un magasin" />
              </SelectTrigger>
              <SelectContent>
                {magasins.map((m) => (
                  <SelectItem key={m.id} value={String(m.id)}>{m.nom}</SelectItem>
                ))}
              </SelectContent>
            </Select>
            {formErrors.id_magasin && <p className="text-xs text-red-400 mt-1">{formErrors.id_magasin}</p>}
          </div>

          <div>
            <Label className="text-sm font-medium text-white/80">Description</Label>
            <Textarea
              value={form.description}
              onChange={(e) => setForm(f => ({ ...f, description: e.target.value }))}
              placeholder="Optionnel"
              rows={3}
              className="mt-1.5 bg-royal-700 text-white placeholder:text-white/40 border-royal-600 focus:border-royal-500 focus:ring-royal-500"
            />
          </div>

          <div className="flex justify-end gap-3 pt-2">
            <Button
              type="button"
              variant="outline"
              onClick={() => setModalOpen(false)}
              disabled={savingPeriode}
              className="border-white/30 bg-transparent text-white hover:bg-white/10 hover:text-white"
            >
              Annuler
            </Button>
            <Button type="submit" disabled={savingPeriode} className="bg-white text-royal-800 hover:bg-royal-50">
              {savingPeriode ? <Loader2 className="w-4 h-4 mr-2 animate-spin" /> : <Plus className="w-4 h-4 mr-2" />}
              Créer la période
            </Button>
          </div>
        </form>
      </SlidePanel>
    </div>
  );
}
