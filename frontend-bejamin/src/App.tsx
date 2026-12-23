import { BrowserRouter, Routes, Route, Navigate } from 'react-router-dom';
import { Layout } from './components/layout/Layout';
import { Login } from './pages/Login';
import { Dashboard } from './pages/Dashboard';
import { FournisseurBons } from './pages/FournisseurBons';
import { BonCommande } from './pages/BonCommande';
import { BonCommandeForm } from './pages/BonCommandeForm';
import { BonCommandeDetails } from './pages/BonCommandeDetails';
import { ReceptionList } from './pages/ReceptionList';
import { ReceptionForm } from './pages/ReceptionForm';
import { Validation } from './pages/Validation';
import { ValidationBonCommande } from './pages/ValidationBonCommande';
import { ValidationSortieStock } from './pages/ValidationSortieStock';
import { ValidationRetourStock } from './pages/ValidationRetourStock';
import { InventaireAudit } from './pages/InventaireAudit';
import { RapportInventaire } from './pages/RapportInventaire';
import { Produits } from './pages/Produits';
import { ProduitForm } from './pages/ProduitForm';
import { ProduitDetails } from './pages/ProduitDetails';
import { StockLotSerie } from './pages/StockLotSerie';
import { StockLotSerieForm } from './pages/StockLotSerieForm';
import { SortieStockForm } from './pages/SortieStockForm';
import { SortieForm } from './pages/SortieForm';
import { StockMouvementProduit } from './pages/StockMouvementProduit';
import { StockMouvementProduitDetails } from './pages/StockMouvementProduitDetails';
import { TracabiliteList } from './pages/TracabiliteList';
import { TracabiliteForm } from './pages/TracabiliteForm';
import { TracabiliteDetails } from './pages/TracabiliteDetails';
import { CuissonList } from './pages/CuissonList';
import { CuissonForm } from './pages/CuissonForm';
import { CuissonDetails } from './pages/CuissonDetails';
import { AtelierList } from './pages/AtelierList';
import { AtelierForm } from './pages/AtelierForm';
import { AtelierDetails } from './pages/AtelierDetails';
import { SuiviChloreList } from './pages/SuiviChloreList';
import { SuiviChloreForm } from './pages/SuiviChloreForm';
import { SuiviChloreDetails } from './pages/SuiviChloreDetails';
import { ControleLivraisonList } from './pages/ControleLivraisonList';
import { ControleLivraisonForm } from './pages/ControleLivraisonForm';
import { ControleLivraisonDetails } from './pages/ControleLivraisonDetails';
import { RetourStock } from './pages/RetourStock';
import { RetourForm } from './pages/RetourForm';
import { RetourDetail } from './pages/RetourDetail';
import { Partenaires } from './pages/Partenaires';
import { PartenaireForm } from './pages/PartenaireForm';
import { PartenaireDetails } from './pages/PartenaireDetails';
import { ConfigurationMagasin } from './pages/ConfigurationMagasin';
import { ConfigurationDepartement } from './pages/ConfigurationDepartement';
import { ConfigurationDevise } from './pages/ConfigurationDevise';
import { ConfigurationUnite } from './pages/ConfigurationUnite';
import { ConfigurationTauxConversion } from './pages/ConfigurationTauxConversion';
import { ConfigurationCategorie } from './pages/ConfigurationCategorie';
import { ConfigurationParametre } from './pages/ConfigurationParametre';
import { PurgeStock } from './pages/PurgeStock';
import { ConfigurationUtilisateurs } from './pages/ConfigurationUtilisateurs';
import { ConfigurationUtilisateurForm } from './pages/ConfigurationUtilisateurForm';
import { ConfigurationRoles } from './pages/ConfigurationRoles';
import { ConfigurationRoleForm } from './pages/ConfigurationRoleForm';
import { ConfigurationPermissions } from './pages/ConfigurationPermissions';
import { ConfigurationPermissionForm } from './pages/ConfigurationPermissionForm';
import { AuditList } from './pages/AuditList';
import { AuditDetail } from './pages/AuditDetail';
import { AlertesActivite } from './pages/AlertesActivite';
import { MonProfil } from './pages/MonProfil';
import { FicheTechniqueList } from './pages/FicheTechniqueList';
import { FicheTechniqueForm } from './pages/FicheTechniqueForm';
import { FicheTechniqueDetails } from './pages/FicheTechniqueDetails';
import { EntreeRecette } from './pages/EntreeRecette';
import { RapportRecette } from './pages/RapportRecette';
import { FicheTechniqueMenuList } from './pages/FicheTechniqueMenuList';
import { FicheTechniqueMenuForm } from './pages/FicheTechniqueMenuForm';
import { FicheTechniqueMenuDetails } from './pages/FicheTechniqueMenuDetails';
import { RapportFicheTechnique } from './pages/RapportFicheTechnique';
import { RapportFicheTechniqueDetails } from './pages/RapportFicheTechniqueDetails';
import { BonCommandeRapport } from './pages/rapports/BonCommandeRapport';
import { BonCommandeRapportDetails } from './pages/rapports/BonCommandeRapportDetails';
import { BonLivraisonRapport } from './pages/rapports/BonLivraisonRapport';
import { BonLivraisonRapportDetails } from './pages/rapports/BonLivraisonRapportDetails';
import { RapportStock } from './pages/rapports/RapportStock';
import { VariationStock } from './pages/rapports/VariationStock';
import { RapportClient } from './pages/rapports/RapportClient';
import { RapportClientDetails } from './pages/rapports/RapportClientDetails';
import { RapportSortie } from './pages/rapports/RapportSortie';
import { RapportSortieDetails } from './pages/rapports/RapportSortieDetails';
import { RapportAchat } from './pages/rapports/RapportAchat';
import { RapportAchatDetails } from './pages/rapports/RapportAchatDetails';
import { RapportFournisseur } from './pages/rapports/RapportFournisseur';
import { InventaireTheorique } from './pages/rapports/InventaireTheorique';
import { ConsommationsClients } from './pages/rapports/ConsommationsClients';
import { ConsommationClientDetails } from './pages/rapports/ConsommationClientDetails';
import { RuptureStock } from './pages/rapports/RuptureStock';
import { StockBas } from './pages/rapports/StockBas';
import { VariationsPrix } from './pages/rapports/VariationsPrix';
import { AvoirList } from './pages/facturation/AvoirList';
import { AvoirForm } from './pages/facturation/AvoirForm';
import { AvoirDetails } from './pages/facturation/AvoirDetails';
import { ProtectedRoute } from './components/auth/ProtectedRoute';
import { ToastProvider } from './hooks/useToast';

function App() {
  return (
    <ToastProvider>
    <BrowserRouter basename="/Fondeg">
      <Routes>
        <Route path="/login" element={<Login />} />

        <Route
          path="/"
          element={
            <ProtectedRoute>
              <Layout />
            </ProtectedRoute>
          }
        >
          <Route index element={<Dashboard />} />
          <Route path="dashboard" element={<Dashboard />} />
          <Route path="dashboard/fournisseur/:id" element={<FournisseurBons />} />
          <Route path="produits" element={<Produits />} />
          <Route path="produits/creer" element={<ProduitForm />} />
          <Route path="produits/:id/modifier" element={<ProduitForm />} />
          <Route path="produits/:id" element={<ProduitDetails />} />
          <Route path="bon-commande" element={<BonCommande />} />
          <Route path="bon-commande/creer" element={<BonCommandeForm />} />
          <Route path="bon-commande/:id/modifier" element={<BonCommandeForm />} />
          <Route path="bon-commande/:id" element={<BonCommandeDetails />} />
          <Route path="reception" element={<ReceptionList />} />
          <Route path="reception/:id" element={<ReceptionForm />} />
          <Route path="validation" element={<Validation />} />
          <Route path="validation/bon-commande" element={<ValidationBonCommande />} />
          <Route path="validation/sortie-stock" element={<ValidationSortieStock />} />
          <Route path="validation/retour-stock" element={<ValidationRetourStock />} />
          <Route path="audit/inventaire" element={<InventaireAudit />} />
          <Route path="audit/rapport-inventaire" element={<RapportInventaire />} />
          <Route path="validation/periode-inventaire" element={<Navigate to="/audit/inventaire" replace />} />
          <Route path="validation/saisie-inventaire" element={<Navigate to="/audit/inventaire" replace />} />
          <Route path="validation/ajustement" element={<Navigate to="/audit/rapport-inventaire" replace />} />
          <Route path="validation/ajustement-produit" element={<Navigate to="/audit/rapport-inventaire" replace />} />
          <Route path="configuration/magasin" element={<ConfigurationMagasin />} />
          <Route path="configuration/departement" element={<ConfigurationDepartement />} />
          <Route path="configuration/devise" element={<ConfigurationDevise />} />
          <Route path="configuration/unite" element={<ConfigurationUnite />} />
          <Route path="configuration/taux-change" element={<ConfigurationTauxConversion />} />
          <Route path="configuration/categorie" element={<ConfigurationCategorie />} />
          <Route path="configuration/parametres" element={<ConfigurationParametre />} />
          <Route path="configuration/purge-stock" element={<PurgeStock />} />
          <Route path="partenaire" element={<Partenaires />} />
          <Route path="partenaire/creer" element={<PartenaireForm />} />
          <Route path="partenaire/:id/modifier" element={<PartenaireForm />} />
          <Route path="partenaire/:id" element={<PartenaireDetails />} />
          <Route path="stock/lot-serie" element={<StockLotSerie />} />
          <Route path="stock/lot-serie/creer" element={<StockLotSerieForm />} />
          <Route path="stock/lot-serie/:id/modifier" element={<StockLotSerieForm />} />
          <Route path="stock/sortie" element={<SortieStockForm />} />
          <Route path="stock/sortie/creer" element={<SortieForm />} />
          <Route path="stock/sortie/:id/modifier" element={<SortieForm />} />
          <Route path="stock/retour" element={<RetourStock />} />
          <Route path="stock/retour/creer" element={<RetourForm />} />
          <Route path="stock/retour/:id/modifier" element={<RetourForm />} />
          <Route path="stock/retour/:id" element={<RetourDetail />} />
          <Route path="stock/mouvement-produit" element={<StockMouvementProduit />} />
          <Route path="stock/mouvement-produit/:id" element={<StockMouvementProduitDetails />} />
          <Route path="stock/tracabilite" element={<TracabiliteList />} />
          <Route path="stock/tracabilite/creer" element={<TracabiliteForm />} />
          <Route path="stock/tracabilite/:id/modifier" element={<TracabiliteForm />} />
          <Route path="stock/tracabilite/:id" element={<TracabiliteDetails />} />
          <Route path="stock/cuisson" element={<CuissonList />} />
          <Route path="stock/cuisson/creer" element={<CuissonForm />} />
          <Route path="stock/cuisson/:id/modifier" element={<CuissonForm />} />
          <Route path="stock/cuisson/:id" element={<CuissonDetails />} />
          <Route path="stock/atelier" element={<AtelierList />} />
          <Route path="stock/atelier/creer" element={<AtelierForm />} />
          <Route path="stock/atelier/:id/modifier" element={<AtelierForm />} />
          <Route path="stock/atelier/:id" element={<AtelierDetails />} />
          <Route path="stock/suivi-chlore" element={<SuiviChloreList />} />
          <Route path="stock/suivi-chlore/creer" element={<SuiviChloreForm />} />
          <Route path="stock/suivi-chlore/:id/modifier" element={<SuiviChloreForm />} />
          <Route path="stock/suivi-chlore/:id" element={<SuiviChloreDetails />} />
          <Route path="stock/controle-livraison" element={<ControleLivraisonList />} />
          <Route path="stock/controle-livraison/creer" element={<ControleLivraisonForm />} />
          <Route path="stock/controle-livraison/:id/modifier" element={<ControleLivraisonForm />} />
          <Route path="stock/controle-livraison/:id" element={<ControleLivraisonDetails />} />
          <Route path="stock/avoir" element={<AvoirList />} />
          <Route path="stock/avoir/creer" element={<AvoirForm />} />
          <Route path="stock/avoir/:id" element={<AvoirDetails />} />
          <Route path="recettes/creation" element={<FicheTechniqueList />} />
          <Route path="recettes/creation/nouveau" element={<FicheTechniqueForm />} />
          <Route path="recettes/creation/:id/:action" element={<FicheTechniqueForm />} />
          <Route path="recettes/creation/:id" element={<FicheTechniqueDetails />} />
          <Route path="recettes/entree" element={<EntreeRecette />} />
          <Route path="recettes/rapport" element={<RapportRecette />} />
          <Route path="recettes/fiche-technique" element={<FicheTechniqueMenuList />} />
          <Route path="recettes/fiche-technique/nouveau" element={<FicheTechniqueMenuForm />} />
          <Route path="recettes/fiche-technique/:id/:action" element={<FicheTechniqueMenuForm />} />
          <Route path="recettes/fiche-technique/:id" element={<FicheTechniqueMenuDetails />} />
          <Route path="recettes/rapport-ft" element={<RapportFicheTechnique />} />
          <Route path="recettes/rapport-ft/:id" element={<RapportFicheTechniqueDetails />} />
          <Route path="rapports/bon-commande" element={<BonCommandeRapport />} />
          <Route path="rapports/bon-commande/:id" element={<BonCommandeRapportDetails />} />
          <Route path="rapports/bon-livraison" element={<BonLivraisonRapport />} />
          <Route path="rapports/bon-livraison/:id" element={<BonLivraisonRapportDetails />} />
          <Route path="rapports/stock" element={<RapportStock />} />
          <Route path="rapports/variation-stock" element={<VariationStock />} />
          <Route path="rapports/client" element={<RapportClient />} />
          <Route path="rapports/client/:id" element={<RapportClientDetails />} />
          <Route path="rapports/sortie" element={<RapportSortie />} />
          <Route path="rapports/sortie/:id" element={<RapportSortieDetails />} />
           <Route path="rapports/achat" element={<RapportAchat />} />
           <Route path="rapports/achat/:id" element={<RapportAchatDetails />} />
          <Route path="rapports/fournisseur" element={<RapportFournisseur />} />
          <Route path="rapports/inventaire-theorique" element={<InventaireTheorique />} />
          <Route path="rapports/consommations" element={<ConsommationsClients />} />
          <Route path="rapports/consommations/:id" element={<ConsommationClientDetails />} />
          <Route path="rapports/rupture-stock" element={<RuptureStock />} />
          <Route path="rapports/stock-bas" element={<StockBas />} />
          <Route path="rapports/variations-prix" element={<VariationsPrix />} />
          <Route path="configuration/utilisateurs" element={<ConfigurationUtilisateurs />} />
          <Route path="configuration/utilisateurs/nouveau" element={<ConfigurationUtilisateurForm />} />
          <Route path="configuration/utilisateurs/:id/modifier" element={<ConfigurationUtilisateurForm />} />
          <Route path="configuration/roles" element={<ConfigurationRoles />} />
          <Route path="configuration/roles/nouveau" element={<ConfigurationRoleForm />} />
          <Route path="configuration/roles/:id/modifier" element={<ConfigurationRoleForm />} />
          <Route path="configuration/permissions" element={<ConfigurationPermissions />} />
          <Route path="configuration/permissions/nouveau" element={<ConfigurationPermissionForm />} />
          <Route path="configuration/permissions/:id/modifier" element={<ConfigurationPermissionForm />} />
          <Route path="audit" element={<AuditList />} />
          <Route path="audit/alertes-activite" element={<AlertesActivite />} />
          <Route path="audit/:id" element={<AuditDetail />} />
          <Route path="profil" element={<MonProfil />} />
        </Route>


      </Routes>
    </BrowserRouter>
    </ToastProvider>
  );
}

export default App;
