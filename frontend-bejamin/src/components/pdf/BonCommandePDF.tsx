import { Image, Document, Page, View, Text, StyleSheet } from '@react-pdf/renderer';
import { PDF_LOGO_SRC, PDF_LOGO_STYLE } from './pdfLogo';
import type { BonCommande } from '../../types/bon-commande';
import { formatCurrency, formatNumber } from '../../lib/format';
import { sortAlpha } from '../../lib/sort';

function formatDate(dateStr: string | null | undefined): string {
  if (!dateStr) return '-';
  const parts = dateStr.split('T')[0];
  if (parts && /^\d{4}-\d{2}-\d{2}$/.test(parts)) {
    const [y, m, d] = parts.split('-');
    return `${d}/${m}/${y}`;
  }
  return dateStr;
}

const styles = StyleSheet.create({
  page: { padding: 35, fontSize: 9, fontFamily: 'Helvetica' },
  header: { marginBottom: 20, borderBottom: '2 solid #1e3a5f', paddingBottom: 12 },
  companyName: { fontSize: 16, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 3 },
  companyInfo: { fontSize: 7.5, color: '#555', lineHeight: 1.5 },
  titleSection: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 16, marginTop: 5 },
  titleBox: { flex: 1 },
  title: { fontSize: 13, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 2 },
  subtitle: { fontSize: 8, color: '#666' },
  infoBox: { alignItems: 'flex-end', flex: 1 },
  infoText: { fontSize: 8, color: '#444', lineHeight: 1.6 },
  section: { marginBottom: 12 },
  sectionTitle: { fontSize: 9, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 5, paddingBottom: 3, borderBottom: '1 solid #ddd' },
  row: { flexDirection: 'row', marginBottom: 2 },
  label: { width: 100, fontSize: 8, color: '#888' },
  value: { flex: 1, fontSize: 8, color: '#333' },
  table: { marginTop: 4 },
  tableHeader: { flexDirection: 'row', backgroundColor: '#1e3a5f', padding: 6, borderRadius: 2 },
  tableHeaderCell: { color: '#fff', fontSize: 7.5, fontWeight: 'bold' },
  colProduit: { width: '28%' },
  colQte: { width: '10%', textAlign: 'right' },
  colRecu: { width: '10%', textAlign: 'right' },
  colPrix: { width: '14%', textAlign: 'right' },
  colPrixRecu: { width: '14%', textAlign: 'right' },
  colTotal: { width: '24%', textAlign: 'right' },
  produitNom: { fontSize: 7.5, color: '#333', fontWeight: 'bold' },
  produitCode: { fontSize: 6.5, color: '#999', marginTop: 1 },
  repRef: { width: 60, paddingHorizontal: 3 },
  repProduit: { width: 180, paddingHorizontal: 3 },
  repQte: { width: 45, textAlign: 'right', paddingHorizontal: 3 },
  repMontant: { width: 85, textAlign: 'right', paddingHorizontal: 3 },
  repStatut: { width: 100, paddingHorizontal: 3 },
  tableRow: { flexDirection: 'row', padding: 5, borderBottom: '1 solid #f0f0f0', alignItems: 'center' },
  tableRowAlt: { backgroundColor: '#f9f9f9' },
  tableCell: { fontSize: 7.5, color: '#333' },
  tableCellRight: { fontSize: 7.5, color: '#333', textAlign: 'right' },
  totalSection: { marginTop: 12, borderTop: '1 solid #ddd', paddingTop: 8, alignItems: 'flex-end' },
  totalRow: { flexDirection: 'row', marginBottom: 3 },
  totalLabel: { fontSize: 9, color: '#666', marginRight: 20, width: 100, textAlign: 'right' },
  totalValue: { fontSize: 9, fontWeight: 'bold', color: '#1e3a5f', width: 120, textAlign: 'right' },
  footer: { position: 'absolute', bottom: 30, left: 35, right: 35, borderTop: '1 solid #ddd', paddingTop: 8, flexDirection: 'row', justifyContent: 'space-between' },
  footerText: { fontSize: 7, color: '#999' },
  statutBadge: { fontSize: 7.5, padding: '2 6', borderRadius: 2, color: '#fff', marginTop: 3, alignSelf: 'flex-start' },
});

interface Props {
  bon: BonCommande;
}

const statutColors: Record<string, string> = {
  BROUILLON: '#f59e0b',
  'REÇU PARTIELLEMENT': '#8b5cf6',
  REÇU: '#10b981',
  CLOTURE: '#ef4444',
};

const statutLabels: Record<string, string> = {
  BROUILLON: 'Brouillon',
  'REÇU PARTIELLEMENT': 'Reçu partiellement',
  REÇU: 'Reçu',
  CLOTURE: 'Clôturé',
};

export function BonCommandePDF({ bon }: Props) {
  const lignes = sortAlpha(bon.lignes || [], (l) => l.produit?.nom);

  const receptions = sortAlpha((bon.receptions_liste || []).flatMap((r) =>
    (r.lignes || []).map((l) => ({
      reference: r.reference_reception,
      date: r.date || '',
      produit: l.produit || '-',
      numero_lot: l.numero_lot || '-',
      quantite: l.quantite,
      montant: l.montant,
      statut: l.statut || '',
    })),
  ), (r) => r.produit);

  const deviseCode = bon.devise?.code || lignes[0]?.devise?.code || 'USD';
  const totalCommande = lignes.reduce((s, l) => s + (Number(l.quantite_commandee) || 0) * (Number(l.prix_unitaire_ht) || 0), 0);
  const totalRecuMontant = lignes.reduce(
    (s, l) => s + (l.montant_recu !== undefined ? Number(l.montant_recu) || 0 : (Number(l.quantite_recue) || 0) * (Number(l.prix_unitaire_ht) || 0)),
    0,
  );
  const statutLabelsReception: Record<string, string> = { VALIDÉ: 'Validé', REJETÉ: 'Rejeté', 'EN ATTENTE': 'En attente' };
  const rejetees = receptions.filter((r) => r.statut === 'REJETÉ');

  return (
    <Document>
      <Page size="A4" style={styles.page}>
        <View style={styles.header}>
          <Image src={PDF_LOGO_SRC} style={PDF_LOGO_STYLE} />
          <Text style={styles.companyName}>FONDEG CATERING CONGO SA</Text>
          <Text style={styles.companyInfo}>
            Aéroport de Ndjili, Commune de Nsele, Kinshasa, RDC{'\n'}
            ID.NAT 01-856-N58TA1008392J | RCCM/CD/KIN/RCCM/13-BO66
          </Text>
        </View>

        <View style={styles.titleSection}>
          <View style={styles.titleBox}>
            <Text style={styles.title}>Bon de Commande</Text>
            <Text style={styles.subtitle}>N° {bon.numero_commande}</Text>
          </View>
          <View style={styles.infoBox}>
            <Text style={styles.infoText}>Date: {formatDate(bon.date_commande)}</Text>
            {bon.date_livraison_prevue ? (
              <Text style={styles.infoText}>Livraison prévue: {formatDate(bon.date_livraison_prevue)}</Text>
            ) : null}
            <Text style={[styles.statutBadge, { backgroundColor: statutColors[bon.statut] || '#999' }]}>
              {statutLabels[bon.statut] || bon.statut}
            </Text>
          </View>
        </View>

        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Informations</Text>
          <View style={styles.row}><Text style={styles.label}>Fournisseur:</Text><Text style={styles.value}>{bon.partenaire?.nom || '-'}</Text></View>
          <View style={styles.row}><Text style={styles.label}>Destination:</Text><Text style={styles.value}>{bon.magasin_destination?.nom || '-'}</Text></View>
          {bon.commentaire ? (
            <View style={styles.row}><Text style={styles.label}>Commentaire:</Text><Text style={styles.value}>{bon.commentaire}</Text></View>
          ) : null}
        </View>

        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Lignes de commande</Text>
          <View style={styles.table}>
            <View style={styles.tableHeader}>
              <Text style={[styles.tableHeaderCell, styles.colProduit]}>Produit</Text>
              <Text style={[styles.tableHeaderCell, styles.colQte]}>Qté cmd.</Text>
              <Text style={[styles.tableHeaderCell, styles.colRecu]}>Reçue</Text>
              <Text style={[styles.tableHeaderCell, styles.colPrix]}>Prix unit.</Text>
              <Text style={[styles.tableHeaderCell, styles.colPrixRecu]}>Prix reçu</Text>
              <Text style={[styles.tableHeaderCell, styles.colTotal]}>Total</Text>
            </View>
            {lignes.map((l, i) => {
              const recu = Number(l.quantite_recue) || 0;
              const prixRecu = recu > 0 && l.montant_recu !== undefined ? Number(l.montant_recu) / recu : null;
              const montantLigne = (Number(l.quantite_commandee) || 0) * (Number(l.prix_unitaire_ht) || 0);
              return (
                <View key={l.id} style={[styles.tableRow, i % 2 === 1 ? styles.tableRowAlt : {}]}>
                  <View style={[styles.tableCell, styles.colProduit]}>
                    <Text style={styles.produitNom}>{l.produit?.nom || '-'}</Text>
                    <Text style={styles.produitCode}>{l.produit?.code_article || ''}</Text>
                  </View>
                  <Text style={[styles.tableCellRight, styles.colQte]}>{formatNumber(l.quantite_commandee)}</Text>
                  <Text style={[styles.tableCellRight, styles.colRecu]}>{recu || '-'}</Text>
                  <Text style={[styles.tableCellRight, styles.colPrix]}>{formatCurrency(Number(l.prix_unitaire_ht) || 0)}</Text>
                  <Text style={[styles.tableCellRight, styles.colPrixRecu]}>
                    {prixRecu !== null ? formatCurrency(prixRecu) : '-'}
                  </Text>
                  <Text style={[styles.tableCellRight, styles.colTotal]}>
                    {formatCurrency(montantLigne, l.devise?.code || deviseCode)}
                  </Text>
                </View>
              );
            })}
          </View>
        </View>

        <View style={styles.section}>
          <Text style={styles.sectionTitle}>Réceptions</Text>
          {receptions.length === 0 ? (
            <View style={styles.row}><Text style={styles.value}>Aucune réception</Text></View>
          ) : (
            <View style={styles.table}>
              <View style={styles.tableHeader}>
                <Text style={[styles.tableHeaderCell, styles.repRef]}>Réf.</Text>
                <Text style={[styles.tableHeaderCell, styles.repProduit]}>Produit</Text>
                <Text style={[styles.tableHeaderCell, styles.repQte]}>Qté</Text>
                <Text style={[styles.tableHeaderCell, styles.repMontant]}>Montant</Text>
                <Text style={[styles.tableHeaderCell, styles.repStatut]}>Statut</Text>
              </View>
              {receptions.map((r, i) => (
                <View key={`${r.reference}-${r.numero_lot}-${i}`} style={[styles.tableRow, i % 2 === 1 ? styles.tableRowAlt : {}]}>
                  <Text style={[styles.tableCell, styles.repRef]}>{r.reference}</Text>
                  <Text style={[styles.tableCell, styles.repProduit]}>{r.produit} ({r.numero_lot})</Text>
                  <Text style={[styles.tableCellRight, styles.repQte]}>{formatNumber(r.quantite)}</Text>
                  <Text style={[styles.tableCellRight, styles.repMontant]}>{formatCurrency(r.montant, deviseCode)}</Text>
                  <Text style={[
                    styles.tableCell,
                    styles.repStatut,
                    { color: r.statut === 'REJETÉ' ? '#b91c1c' : r.statut === 'EN ATTENTE' ? '#b45309' : '#047857', fontWeight: 'bold' },
                  ]}>
                    {statutLabelsReception[r.statut] || r.statut || '-'}
                  </Text>
                </View>
              ))}
            </View>
          )}
        </View>

        <View style={styles.totalSection}>
          {rejetees.length > 0 ? (
            <View style={styles.totalRow}>
              <Text style={[styles.totalLabel, { color: '#b91c1c', fontWeight: 'bold', width: '100%', textAlign: 'left' }]}>
                Attention : {rejetees.length} réception(s) rejetée(s)
              </Text>
            </View>
          ) : null}
          <View style={styles.totalRow}>
            <Text style={styles.totalLabel}>Total commandé:</Text>
            <Text style={styles.totalValue}>{formatCurrency(totalCommande, deviseCode)}</Text>
          </View>
          {totalRecuMontant > 0 ? (
            <View style={styles.totalRow}>
              <Text style={styles.totalLabel}>Total reçu:</Text>
              <Text style={styles.totalValue}>{formatCurrency(totalRecuMontant, deviseCode)}</Text>
            </View>
          ) : null}
        </View>

        <View style={styles.footer}>
          <Text style={styles.footerText}>FONDEG CATERING CONGO SA • Aéroport de Ndjili, Kinshasa</Text>
          <Text style={styles.footerText}>Page 1/1</Text>
        </View>
      </Page>
    </Document>
  );
}
