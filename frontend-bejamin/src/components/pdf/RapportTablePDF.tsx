import { Fragment } from 'react';
import { Image, Document, Page, View, Text, StyleSheet } from '@react-pdf/renderer';
import { PDF_LOGO_SRC, PDF_LOGO_STYLE } from './pdfLogo';

const styles = StyleSheet.create({
  page: { padding: 25, fontSize: 8, fontFamily: 'Helvetica' },
  header: { marginBottom: 12, borderBottom: '2 solid #1e3a5f', paddingBottom: 8 },
  companyName: { fontSize: 13, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 2 },
  companyInfo: { fontSize: 7, color: '#555', lineHeight: 1.4 },
  title: { fontSize: 12, fontWeight: 'bold', color: '#1e3a5f', marginTop: 3, marginBottom: 2 },
  subtitle: { fontSize: 7.5, color: '#666', marginBottom: 8 },
  statsRow: { flexDirection: 'row', justifyContent: 'space-between', marginBottom: 10 },
  statBox: { flex: 1, alignItems: 'center', padding: 6, border: '1 solid #e0e0e0', borderRadius: 3, marginHorizontal: 3 },
  statValue: { fontSize: 12, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 2 },
  statLabel: { fontSize: 7, color: '#888' },
  sectionTitle: { fontSize: 8.5, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 4, paddingBottom: 2, borderBottom: '1 solid #ddd' },
  table: { marginTop: 3 },
  tableHeader: { flexDirection: 'row', backgroundColor: '#1e3a5f', paddingVertical: 3, paddingHorizontal: 0 },
  tableHeaderCell: { color: '#fff', fontSize: 6.5, fontWeight: 'bold', paddingHorizontal: 4 },
  tableRow: { flexDirection: 'row', paddingVertical: 3, paddingHorizontal: 0, borderBottom: '1 solid #f0f0f0', alignItems: 'center' },
  tableRowAlt: { backgroundColor: '#f9f9f9' },
  tableCell: { fontSize: 6.5, color: '#333', paddingHorizontal: 4 },
  tableCellRight: { fontSize: 6.5, color: '#333', textAlign: 'right', paddingHorizontal: 4 },
  categoryRow: { flexDirection: 'row', backgroundColor: '#eef2f7', paddingVertical: 3, paddingHorizontal: 3, marginTop: 3 },
  categoryLabel: { fontSize: 7, fontWeight: 'bold', color: '#1e3a5f', textTransform: 'uppercase' },
  subtotalRow: { flexDirection: 'row', backgroundColor: '#dbe7f3', paddingVertical: 4, paddingHorizontal: 0, borderBottom: '1 solid #b8cce0', alignItems: 'center' },
  subtotalCell: { fontSize: 7, fontWeight: 'bold', color: '#1e3a5f', paddingHorizontal: 4 },
  subtotalCellRight: { fontSize: 7, fontWeight: 'bold', color: '#1e3a5f', textAlign: 'right', paddingHorizontal: 4 },
  footer: { position: 'absolute', bottom: 25, left: 25, right: 25, borderTop: '1 solid #ddd', paddingTop: 5, flexDirection: 'row', justifyContent: 'space-between' },
  footerText: { fontSize: 6.5, color: '#999' },
  totalSection: { marginTop: 10, borderTop: '1 solid #1e3a5f', paddingTop: 6, alignSelf: 'flex-end', minWidth: 250 },
  totalRow: { flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center', backgroundColor: '#eef2f7', borderRadius: 3, paddingVertical: 5, paddingHorizontal: 10, marginBottom: 3 },
  totalLabel: { fontSize: 8.5, color: '#1e3a5f', fontWeight: 'bold', marginRight: 20 },
  totalValue: { fontSize: 10, fontWeight: 'bold', color: '#1e3a5f', textAlign: 'right' },
  summarySection: { marginTop: 10, borderTop: '2 solid #1e3a5f', paddingTop: 6 },
  summaryTitle: { fontSize: 8.5, fontWeight: 'bold', color: '#1e3a5f', marginBottom: 5, textTransform: 'uppercase' },
  summaryHeader: { flexDirection: 'row', backgroundColor: '#1e3a5f', paddingVertical: 4, paddingHorizontal: 4 },
  summaryHeaderCell: { fontSize: 7, fontWeight: 'bold', color: '#fff' },
  summaryRow: { flexDirection: 'row', paddingVertical: 4, paddingHorizontal: 4, borderBottom: '1 solid #eee', alignItems: 'center' },
  summaryRowAlt: { backgroundColor: '#f7f9fc' },
  summaryLabel: { fontSize: 7.5, color: '#444', fontWeight: 'bold' },
  summaryCell: { fontSize: 7.5, color: '#333', textAlign: 'right' },
  summaryCellTotal: { fontWeight: 'bold', color: '#1e3a5f' },
  summaryCol: { width: 95, textAlign: 'right', paddingHorizontal: 3 },
});

export interface Column {
  key: string;
  label: string;
  width: string;
  align?: 'left' | 'right';
  render: (row: Record<string, string>) => string;
}

interface Stat {
  label: string;
  value: string;
}

interface ValueSummaryRow {
  label: string;
  food: string;
  lessiviel: string;
  total: string;
}

interface RapportTablePDFProps {
  title: string;
  subtitle?: string;
  period?: string;
  orientation?: 'portrait' | 'landscape';
  columns: Column[];
  rows: Record<string, string>[];
  stats?: Stat[];
  totals?: { label: string; value: string }[];
  valueSummary?: ValueSummaryRow[];
}

/**
 * Ajoute des points de coupure invisibles dans les longues chaînes sans espaces
 * (codes article, références…) pour que le texte passe à la ligne dans sa colonne
 * au lieu de déborder sur la colonne voisine.
 */
function withSoftBreaks(value: unknown): string {
  const text = String(value ?? '');
  if (!text) return text;
  return text
    .replace(/([/_-])/g, '$1\u200B')
    .replace(/([^\s\u200B]{12})/g, '$1\u200B');
}

export function RapportTablePDF({ title, subtitle, period, orientation = 'portrait', columns, rows, stats, totals, valueSummary }: RapportTablePDFProps) {
  return (
    <Document>
      <Page size="A4" orientation={orientation} style={styles.page}>
        <View style={styles.header}>
          <Image src={PDF_LOGO_SRC} style={PDF_LOGO_STYLE} />
          <Text style={styles.companyName}>FONDEG CATERING CONGO SA</Text>
          <Text style={styles.companyInfo}>Aéroport de Ndjili, Commune de Nsele, Kinshasa, RDC</Text>
        </View>

        <Text style={styles.title}>{title}</Text>
        {(subtitle || period) && <Text style={styles.subtitle}>{subtitle ? `${subtitle}${period ? ` — ${period}` : ''}` : period}</Text>}

        {stats && stats.length > 0 && (
          <View style={styles.statsRow}>
            {stats.map((s, i) => (
              <View key={i} style={styles.statBox}>
                <Text style={styles.statValue}>{s.value}</Text>
                <Text style={styles.statLabel}>{s.label}</Text>
              </View>
            ))}
          </View>
        )}

        <Text style={styles.sectionTitle}>Détail</Text>
        <View style={styles.table}>
          <View style={styles.tableHeader}>
            {columns.map((col) => (
              <Text key={col.key} style={[styles.tableHeaderCell, { width: col.width, textAlign: col.align || 'left' }]}>
                {col.label}
              </Text>
            ))}
          </View>
          {rows.map((row, i) => {
            const isSubtotal = row._subtotal === '1';
            const showCategory = i === 0 || (rows[i - 1]?.categorie ?? '') !== (row.categorie ?? '');
            return (
              <Fragment key={i}>
                {showCategory && row.categorie ? (
                  <View style={styles.categoryRow}>
                    <Text style={styles.categoryLabel}>{row.categorie}</Text>
                  </View>
                ) : null}
                <View style={[styles.tableRow, i % 2 === 1 ? styles.tableRowAlt : {}, isSubtotal ? styles.subtotalRow : {}]}>
                  {columns.map((col) => (
                    <Text key={col.key} style={[
                      { width: col.width, textAlign: col.align || 'left' },
                      isSubtotal
                        ? (col.align === 'right' ? styles.subtotalCellRight : styles.subtotalCell)
                        : (col.align === 'right' ? styles.tableCellRight : styles.tableCell),
                    ]}>
                      {withSoftBreaks(col.render(row))}
                    </Text>
                  ))}
                </View>
              </Fragment>
            );
          })}
        </View>

        {totals && totals.length > 0 && (
          <View style={styles.totalSection}>
            {totals.map((t, i) => (
              <View key={i} style={styles.totalRow}>
                <Text style={styles.totalLabel}>{t.label}</Text>
                <Text style={styles.totalValue}>{t.value}</Text>
              </View>
            ))}
          </View>
        )}

        {valueSummary && valueSummary.length > 0 && (
          <View style={styles.summarySection}>
            <Text style={styles.summaryTitle}>Récapitulatif des valeurs par catégorie</Text>
            <View style={styles.summaryHeader}>
              <Text style={[styles.summaryHeaderCell, { flex: 1, paddingHorizontal: 4 }]}>Catégorie</Text>
              <Text style={[styles.summaryHeaderCell, styles.summaryCol]}>Food</Text>
              <Text style={[styles.summaryHeaderCell, styles.summaryCol]}>Lessiviel</Text>
              <Text style={[styles.summaryHeaderCell, styles.summaryCol]}>Total</Text>
            </View>
            {valueSummary.map((r, i) => (
              <View key={i} style={[styles.summaryRow, i % 2 === 1 ? styles.summaryRowAlt : {}]}>
                <Text style={[styles.summaryLabel, { flex: 1, paddingHorizontal: 4 }]}>{r.label}</Text>
                <Text style={[styles.summaryCell, styles.summaryCol]}>{r.food}</Text>
                <Text style={[styles.summaryCell, styles.summaryCol]}>{r.lessiviel}</Text>
                <Text style={[styles.summaryCell, styles.summaryCol, styles.summaryCellTotal]}>{r.total}</Text>
              </View>
            ))}
          </View>
        )}

        <View style={styles.footer}>
          <Text style={styles.footerText}>FONDEG CATERING CONGO SA • Aéroport de Ndjili, Kinshasa</Text>
          <Text style={styles.footerText}>Page 1/1</Text>
        </View>
      </Page>
    </Document>
  );
}
