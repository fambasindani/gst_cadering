import { Image, Document, Page, View, Text, StyleSheet } from '@react-pdf/renderer';
import { PDF_LOGO_SRC, PDF_LOGO_STYLE } from './pdfLogo';
import { formatNumber } from '../../lib/format';
import { sortAlpha } from '../../lib/sort';
import type { PeriodeInventaire, Ajustement } from '../../types/validation';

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
  page: { padding: 40, fontSize: 9, fontFamily: 'Helvetica' },
  header: { marginBottom: 18, borderBottom: '2 solid #1e3a5f', paddingBottom: 12 },
  companyName: { fontSize: 16, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 3 },
  companyInfo: { fontSize: 7.5, color: '#555', lineHeight: 1.5 },
  titleBlock: { marginTop: 12, marginBottom: 16, alignItems: 'center' },
  title: { fontSize: 15, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 3 },
  subtitle: { fontSize: 9, color: '#666' },
  infoSection: { marginBottom: 14 },
  infoRow: { flexDirection: 'row', marginBottom: 3 },
  infoLabel: { width: 120, fontSize: 8.5, color: '#888' },
  infoValue: { flex: 1, fontSize: 8.5, color: '#333' },
  totalEcartBox: { flexDirection: 'row', alignItems: 'center', justifyContent: 'space-between', padding: 8, backgroundColor: '#eef2f7', borderRadius: 4, marginBottom: 12 },
  totalEcartLabel: { fontSize: 9, fontWeight: 'bold', color: '#1e3a5f' },
  totalEcartValue: { fontSize: 14, fontWeight: 'bold' },
  sectionTitle: { fontSize: 10, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 6, paddingBottom: 3, borderBottom: '1 solid #ddd' },
  table: { marginTop: 4 },
  tableHeader: { flexDirection: 'row', backgroundColor: '#1e3a5f', padding: 6, borderRadius: 2 },
  th: { color: '#fff', fontSize: 7.5, fontWeight: 'bold' },
  thProduit: { width: '55%' },
  thTheorique: { width: '15%', textAlign: 'right' },
  thPhysique: { width: '15%', textAlign: 'right' },
  thEcart: { width: '15%', textAlign: 'right' },
  tr: { flexDirection: 'row', padding: 5, borderBottom: '1 solid #f0f0f0', alignItems: 'center' },
  trAlt: { backgroundColor: '#f9f9f9' },
  td: { fontSize: 7.5, color: '#333' },
  tdRight: { fontSize: 7.5, color: '#333', textAlign: 'right' },
  tdProduit: { width: '55%' },
  tdTheorique: { width: '15%', textAlign: 'right' },
  tdPhysique: { width: '15%', textAlign: 'right' },
  tdEcart: { width: '15%', textAlign: 'right' },
  footer: { position: 'absolute', bottom: 30, left: 40, right: 40, borderTop: '1 solid #ddd', paddingTop: 8, flexDirection: 'row', justifyContent: 'space-between' },
  footerText: { fontSize: 7, color: '#999' },
});

function ecartLabel(val: number): string {
  return `${val > 0 ? '+' : ''}${formatNumber(val)}`;
}

interface Props {
  periode: PeriodeInventaire;
  data: Ajustement[];
  totalEcart: number;
}

export function AjustementsPDF({ periode, data, totalEcart }: Props) {
  const sortedData = sortAlpha(data, (aj) => aj.produit);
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

        <View style={styles.titleBlock}>
          <Text style={styles.title}>Ajustements — {periode.libelle}</Text>
          <Text style={styles.subtitle}>Liste des écarts d'inventaire constatés</Text>
        </View>

        <View style={styles.infoSection}>
          <View style={styles.infoRow}>
            <Text style={styles.infoLabel}>Période :</Text>
            <Text style={styles.infoValue}>{formatDate(periode.date_debut)} au {formatDate(periode.date_fin)}</Text>
          </View>
          <View style={styles.infoRow}>
            <Text style={styles.infoLabel}>Magasin :</Text>
            <Text style={styles.infoValue}>{periode.magasin?.nom || '-'}</Text>
          </View>
        </View>

        <View style={styles.totalEcartBox}>
          <Text style={styles.totalEcartLabel}>Total écart</Text>
          <Text style={[styles.totalEcartValue, { color: totalEcart > 0 ? '#16a34a' : totalEcart < 0 ? '#dc2626' : '#6b7280' }]}>
            {ecartLabel(totalEcart)}
          </Text>
        </View>

        <Text style={styles.sectionTitle}>Détail des ajustements</Text>
        <View style={styles.table}>
          <View style={styles.tableHeader}>
            <Text style={[styles.th, styles.thProduit]}>Produit</Text>
            <Text style={[styles.th, styles.thTheorique]}>Stock théorique</Text>
            <Text style={[styles.th, styles.thPhysique]}>Stock physique</Text>
            <Text style={[styles.th, styles.thEcart]}>Écart</Text>
          </View>
          {sortedData.map((aj, i) => (
            <View key={i} style={[styles.tr, i % 2 === 1 ? styles.trAlt : {}]}>
              <Text style={[styles.td, styles.tdProduit]}>{aj.produit}</Text>
              <Text style={[styles.tdRight, styles.tdTheorique]}>{formatNumber(aj.stock_theorique)}</Text>
              <Text style={[styles.tdRight, styles.tdPhysique]}>{formatNumber(aj.stock_physique)}</Text>
              <Text style={[styles.tdRight, styles.tdEcart]}>{ecartLabel(aj.ecart)}</Text>
            </View>
          ))}
        </View>

        <View style={styles.footer}>
          <Text style={styles.footerText}>FONDEG CATERING CONGO SA • Aéroport de Ndjili, Kinshasa</Text>
          <Text style={styles.footerText}>Ajustements — {periode.libelle}</Text>
        </View>
      </Page>
    </Document>
  );
}
