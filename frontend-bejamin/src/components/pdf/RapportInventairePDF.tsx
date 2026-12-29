import { Image, Document, Page, View, Text, StyleSheet } from '@react-pdf/renderer';
import { PDF_LOGO_SRC, PDF_LOGO_STYLE } from './pdfLogo';
import { formatNumber } from '../../lib/format';
import { sortAlpha } from '../../lib/sort';
import type { Inventaire, PeriodeInventaire, InventaireResume } from '../../types/validation';

function formatDate(dateStr?: string | null): string {
  if (!dateStr) return '-';
  const part = dateStr.split('T')[0];
  const [y, m, d] = part.split('-');
  return y && m && d ? `${d}/${m}/${y}` : dateStr;
}

function ecartLabel(val: number): string {
  return `${val > 0 ? '+' : ''}${formatNumber(val)}`;
}

const styles = StyleSheet.create({
  page: { padding: 32, fontSize: 8.5, fontFamily: 'Helvetica', backgroundColor: '#ffffff' },
  header: { marginBottom: 14, borderBottom: '2 solid #1e3a5f', paddingBottom: 10, flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' },
  headerLeft: { flex: 1 },
  companyName: { fontSize: 15, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 2 },
  companyInfo: { fontSize: 7, color: '#555', lineHeight: 1.5 },
  titleBlock: { marginBottom: 12, alignItems: 'center' },
  title: { fontSize: 15, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 3 },
  subtitle: { fontSize: 8.5, color: '#666' },
  infoGrid: { flexDirection: 'row', flexWrap: 'wrap', marginBottom: 12, border: '1 solid #e5e7eb', borderRadius: 4, padding: 8, backgroundColor: '#f9fafb' },
  infoItem: { width: '33.33%', marginBottom: 5 },
  infoLabel: { fontSize: 7, color: '#888', marginBottom: 1 },
  infoValue: { fontSize: 8.5, color: '#222', fontWeight: 'bold' },
  statsRow: { flexDirection: 'row', gap: 8, marginBottom: 12 },
  statBox: { flex: 1, padding: 7, borderRadius: 4, border: '1 solid #e5e7eb', alignItems: 'center', backgroundColor: '#ffffff' },
  statLabel: { fontSize: 7, color: '#777', marginBottom: 2 },
  statValue: { fontSize: 12, fontWeight: 'bold', color: '#1e3a5f' },
  statGreen: { fontSize: 12, fontWeight: 'bold', color: '#16a34a' },
  statRed: { fontSize: 12, fontWeight: 'bold', color: '#dc2626' },
  sectionTitle: { fontSize: 10, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 5, paddingBottom: 3, borderBottom: '1 solid #d1d5db' },
  table: { border: '1 solid #d1d5db', borderRadius: 3, overflow: 'hidden' },
  tableHeader: { flexDirection: 'row', backgroundColor: '#1e3a5f', paddingVertical: 6, paddingHorizontal: 4 },
  th: { color: '#ffffff', fontSize: 7, fontWeight: 'bold' },
  thN: { width: '4%', textAlign: 'center' },
  thProduit: { width: '27%' },
  thCode: { width: '12%' },
  thMagasin: { width: '10%' },
  thNum: { width: '8.5%', textAlign: 'right' },
  thObs: { width: '13%' },
  tr: { flexDirection: 'row', paddingVertical: 4, paddingHorizontal: 4, borderBottom: '1 solid #f1f5f9', alignItems: 'center' },
  trAlt: { backgroundColor: '#f8fafc' },
  td: { fontSize: 7, color: '#333' },
  tdCenter: { fontSize: 7, color: '#333', textAlign: 'center' },
  tdRight: { fontSize: 7, color: '#333', textAlign: 'right' },
  tdProduit: { width: '27%', fontSize: 7, color: '#111', fontWeight: 'bold' },
  tdCode: { width: '12%', fontSize: 6.5, color: '#555' },
  tdMagasin: { width: '10%', fontSize: 7, color: '#333' },
  footer: { position: 'absolute', bottom: 18, left: 32, right: 32, borderTop: '1 solid #d1d5db', paddingTop: 6, flexDirection: 'row', justifyContent: 'space-between' },
  footerText: { fontSize: 6.5, color: '#888' },
});

interface Props {
  periode: PeriodeInventaire;
  data: Inventaire[];
  resume?: InventaireResume | null;
}

export function RapportInventairePDF({ periode, data, resume }: Props) {
  const sortedData = sortAlpha(data, (i) => i.produit?.nom);
  const totalTheorique = resume?.total_theorique ?? data.reduce((s, i) => s + (i.stock_theorique || 0), 0);
  const totalPhysique = resume?.total_physique ?? data.reduce((s, i) => s + (i.stock_physique_compte || 0), 0);
  const totalEcart = resume?.total_ecart ?? data.reduce((s, i) => s + (i.ecart ?? 0), 0);
  const ecartsPositifs = resume?.ecarts_positifs ?? data.filter(i => (i.ecart ?? 0) > 0).length;
  const ecartsNegatifs = resume?.ecarts_negatifs ?? data.filter(i => (i.ecart ?? 0) < 0).length;
  const sansEcart = resume?.sans_ecart ?? data.filter(i => (i.ecart ?? 0) === 0).length;

  return (
    <Document>
      <Page size="A4" orientation="landscape" style={styles.page}>
        <View style={styles.header}>
          <View style={styles.headerLeft}>
            <Image src={PDF_LOGO_SRC} style={PDF_LOGO_STYLE} />
            <Text style={styles.companyName}>FONDEG CATERING CONGO SA</Text>
            <Text style={styles.companyInfo}>
              Aéroport de Ndjili, Commune de Nsele, Kinshasa, RDC{'\n'}
              ID.NAT 01-856-N58TA1008392J | RCCM/CD/KIN/RCCM/13-BO66
            </Text>
          </View>
          <View style={{ alignItems: 'flex-end' }}>
            <Text style={{ fontSize: 8, color: '#666' }}>Édité le {new Date().toLocaleDateString('fr-FR')}</Text>
            <Text style={{ fontSize: 8, color: '#666' }}>Statut : {periode.statut === 'CLOTURE' ? 'Clôturé' : 'En cours'}</Text>
          </View>
        </View>

        <View style={styles.titleBlock}>
          <Text style={styles.title}>RAPPORT D'INVENTAIRE</Text>
          <Text style={styles.subtitle}>{periode.libelle}</Text>
        </View>

        <View style={styles.infoGrid}>
          <View style={styles.infoItem}>
            <Text style={styles.infoLabel}>Magasin</Text>
            <Text style={styles.infoValue}>{periode.magasin?.nom || '-'}</Text>
          </View>
          <View style={styles.infoItem}>
            <Text style={styles.infoLabel}>Période</Text>
            <Text style={styles.infoValue}>{formatDate(periode.date_debut)} au {formatDate(periode.date_fin)}</Text>
          </View>
          <View style={styles.infoItem}>
            <Text style={styles.infoLabel}>Nombre de produits inventoriés</Text>
            <Text style={styles.infoValue}>{data.length}</Text>
          </View>
        </View>

        <View style={styles.statsRow}>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Stock théorique total</Text>
            <Text style={styles.statValue}>{formatNumber(totalTheorique)}</Text>
          </View>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Stock physique total</Text>
            <Text style={styles.statValue}>{formatNumber(totalPhysique)}</Text>
          </View>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Écart total</Text>
            <Text style={totalEcart > 0 ? styles.statGreen : totalEcart < 0 ? styles.statRed : styles.statValue}>{ecartLabel(totalEcart)}</Text>
          </View>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Excédents</Text>
            <Text style={styles.statGreen}>{ecartsPositifs}</Text>
          </View>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Manquants</Text>
            <Text style={styles.statRed}>{ecartsNegatifs}</Text>
          </View>
          <View style={styles.statBox}>
            <Text style={styles.statLabel}>Sans écart</Text>
            <Text style={styles.statValue}>{sansEcart}</Text>
          </View>
        </View>

        <Text style={styles.sectionTitle}>Détail de l'inventaire</Text>
        <View style={styles.table}>
          <View style={styles.tableHeader}>
            <Text style={[styles.th, styles.thN]}>N°</Text>
            <Text style={[styles.th, styles.thProduit]}>Produit</Text>
            <Text style={[styles.th, styles.thCode]}>Code article</Text>
            <Text style={[styles.th, styles.thMagasin]}>Magasin</Text>
            <Text style={[styles.th, styles.thNum]}>Théorique</Text>
            <Text style={[styles.th, styles.thNum]}>Physique</Text>
            <Text style={[styles.th, styles.thNum]}>Écart</Text>
            <Text style={[styles.th, styles.thNum]}>Écart saisie</Text>
            <Text style={[styles.th, styles.thObs]}>Observation</Text>
          </View>
          {sortedData.map((inv, i) => (
            <View key={inv.id} style={[styles.tr, i % 2 === 1 ? styles.trAlt : {}]} wrap={false}>
              <Text style={[styles.tdCenter, styles.thN]}>{i + 1}</Text>
              <Text style={[styles.tdProduit, styles.thProduit]}>{inv.produit?.nom || '-'}</Text>
              <Text style={[styles.tdCode, styles.thCode]}>{inv.produit?.code_article || '-'}</Text>
              <Text style={[styles.tdMagasin, styles.thMagasin]}>{inv.magasin?.nom || '-'}</Text>
              <Text style={[styles.tdRight, styles.thNum]}>{formatNumber(inv.stock_theorique ?? 0)}</Text>
              <Text style={[styles.tdRight, styles.thNum]}>{formatNumber(inv.stock_physique_compte ?? 0)}</Text>
              <Text style={[
                styles.tdRight, styles.thNum,
                { color: (inv.ecart ?? 0) > 0 ? '#16a34a' : (inv.ecart ?? 0) < 0 ? '#dc2626' : '#333' },
              ]}>
                {ecartLabel(inv.ecart ?? 0)}
              </Text>
              <Text style={[styles.tdRight, styles.thNum]}>{ecartLabel(inv.ecart_saisie ?? inv.ecart ?? 0)}</Text>
              <Text style={[styles.td, styles.thObs]}>{inv.commentaire || '-'}</Text>
            </View>
          ))}
        </View>

        <View style={styles.footer}>
          <Text style={styles.footerText}>FONDEG CATERING CONGO SA — Rapport d'inventaire</Text>
          <Text style={styles.footerText}>{periode.libelle}</Text>
        </View>
      </Page>
    </Document>
  );
}
