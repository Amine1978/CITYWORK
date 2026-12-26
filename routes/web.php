<?php

use App\Enums\Permission;
use App\Http\Controllers\CourrierFichierController;
use App\Http\Controllers\DepenseController;
use App\Http\Controllers\DirectionController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DossierPieceController;
use App\Http\Controllers\ElFatooraController;
use App\Http\Controllers\LogoController;
use App\Http\Controllers\PaiementController;
use App\Http\Controllers\SauvegardeController;
use App\Http\Controllers\SignatureController;
use App\Http\Controllers\VisiteurController;
use App\Livewire\Audit\AuditIndex;
use App\Livewire\Auth\AcceptInvitation;
use App\Livewire\Bureaux\BureauIndex;
use App\Livewire\Centre\CharteEdit;
use App\Livewire\Centre\EditCentre;
use App\Livewire\Clients\ClientIndex;
use App\Livewire\Clients\ClientShow;
use App\Livewire\Comptabilite\ExportComptable;
use App\Livewire\Contrats\AvenantDocument;
use App\Livewire\Contrats\ContratDocument;
use App\Livewire\Contrats\ContratIndex;
use App\Livewire\Courrier\CourrierIndex;
use App\Livewire\Courrier\EnvoisIndex;
use App\Livewire\Dashboard;
use App\Livewire\Demandes\DemandeIndex;
use App\Livewire\Demandes\DemandeShow;
use App\Livewire\Depenses\BudgetsIndex;
use App\Livewire\Depenses\DeclarationTejIndex;
use App\Livewire\Depenses\DepenseIndex;
use App\Livewire\Depenses\DepenseShow;
use App\Livewire\Depenses\FournisseursIndex;
use App\Livewire\Depenses\RecurrentesIndex;
use App\Livewire\Depenses\RetenuesOpereesIndex;
use App\Livewire\Devis\DevisIndex;
use App\Livewire\Devis\DevisShow;
use App\Livewire\Direction\DirectionIndex;
use App\Livewire\Dossiers\DossierIndex;
use App\Livewire\Factures\AvisEcheanceIndex;
use App\Livewire\Factures\ElFatooraIndex;
use App\Livewire\Factures\FactureIndex;
use App\Livewire\Factures\FactureShow;
use App\Livewire\Flex\FlexIndex;
use App\Livewire\Formules\FormuleIndex;
use App\Livewire\Parametres\ModelesDocuments;
use App\Livewire\Parametres\Sauvegardes;
use App\Livewire\Portal\PortalAvis;
use App\Livewire\Portal\PortalCourrier;
use App\Livewire\Portal\PortalDemandes;
use App\Livewire\Portal\PortalDemandeShow;
use App\Livewire\Portal\PortalDevis;
use App\Livewire\Portal\PortalDossier;
use App\Livewire\Portal\PortalFactures;
use App\Livewire\Portal\PortalFlex;
use App\Livewire\Portal\PortalHome;
use App\Livewire\Portal\PortalSalles;
use App\Livewire\Portal\PortalVisiteurs;
use App\Livewire\Profile\ProfilePage;
use App\Livewire\Prospects\DemandeVisite;
use App\Livewire\Prospects\ProspectIndex;
use App\Livewire\Prospects\ProspectShow;
use App\Livewire\Prospects\VisitesAgenda;
use App\Livewire\Rapprochement\RapprochementIndex;
use App\Livewire\Rapprochement\ReleveShow;
use App\Livewire\Relances\RelanceIndex;
use App\Livewire\Salles\SalleIndex;
use App\Livewire\Services\ServiceIndex;
use App\Livewire\Signatures\SignerContrat;
use App\Livewire\Tresorerie\DepotsIndex;
use App\Livewire\Tresorerie\EffetsIndex;
use App\Livewire\Tresorerie\JournalCaisse;
use App\Livewire\Tresorerie\PaiementsIndex;
use App\Livewire\Tresorerie\RetenuesIndex;
use App\Livewire\Users\UserIndex;
use App\Livewire\Visiteurs\VisiteurIndex;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return auth()->check()
        ? redirect()->route(auth()->user()->homeRoute())
        : redirect()->route('login');
})->name('home');

// Sauvegardes : récupération de la dernière archive par un PC (jeton Bearer, script planifié).
Route::get('/sauvegardes/recuperer', [SauvegardeController::class, 'recuperer'])
    ->middleware('throttle:20,1')
    ->name('sauvegardes.recuperer');

Route::get('/marque/{variante}', LogoController::class)
    ->whereIn('variante', ['logo', 'logo_sombre'])
    ->middleware('throttle:120,1')
    ->name('marque.logo');

// Signature d'un contrat par lien personnel (sans compte).
// Paiement en ligne : lien signé sans connexion, retour du prestataire, webhook, simulation.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/paiement/{type}/{id}', [PaiementController::class, 'lien'])
        ->whereIn('type', ['facture', 'avis'])->whereNumber('id')->middleware('signed')->name('paiement.lien');
    Route::post('/paiement/{type}/{id}', [PaiementController::class, 'payerParLien'])
        ->whereIn('type', ['facture', 'avis'])->whereNumber('id')->middleware('signed')->name('paiement.payer');
    Route::get('/paiement/retour/{paiement}', [PaiementController::class, 'retour'])->name('paiement.retour');
    Route::get('/paiement/simulation/{paiement}', [PaiementController::class, 'simulation'])->name('paiement.simulation');
    Route::post('/paiement/simulation/{paiement}', [PaiementController::class, 'simuler'])->name('paiement.simuler');
});
Route::match(['get', 'post'], '/paiement/webhook/{prestataire}', [PaiementController::class, 'webhook'])
    ->whereIn('prestataire', ['konnect', 'flouci', 'clictopay', 'simulation'])->middleware('throttle:120,1')->name('paiement.webhook');

Route::get('/signature/{jeton}', SignerContrat::class)
    ->where('jeton', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('signature.show');
Route::get('/signature/{jeton}/pdf', [SignatureController::class, 'parJeton'])
    ->where('jeton', '[A-Za-z0-9]{48}')->middleware('throttle:30,1')->name('signature.pdf');

// Formulaire public « Demande d'information / Réserver une visite » (sans compte).
Route::get('/demande-de-visite', DemandeVisite::class)
    ->middleware('throttle:30,1')
    ->name('demande.visite');

Route::get('/invitation/{token}', AcceptInvitation::class)
    ->middleware(['guest', 'throttle:20,1'])
    ->name('invitation.accept');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/profil', ProfilePage::class)->name('profile');

    // Back-office (personnel du centre).
    Route::middleware('staff')->group(function () {
        Route::get('/tableau-de-bord', Dashboard::class)
            ->middleware('permission:'.Permission::TableauDeBordVoir->value)
            ->name('dashboard');

        // Tableau de bord de direction, rapport PDF et export Excel.
        Route::middleware('permission:'.Permission::DirectionVoir->value)->group(function () {
            Route::get('/direction', DirectionIndex::class)->name('direction.index');
            Route::get('/direction/rapport.pdf', [DirectionController::class, 'pdf'])->middleware('throttle:20,1')->name('direction.pdf');
            Route::get('/direction/export.xlsx', [DirectionController::class, 'excel'])->middleware('throttle:20,1')->name('direction.excel');
        });

        // Demandes et incidents des clients.
        Route::middleware('permission:'.Permission::DemandesGerer->value)->group(function () {
            Route::get('/demandes', DemandeIndex::class)->name('demandes.index');
            Route::get('/demandes/{demande}', DemandeShow::class)->whereNumber('demande')->name('demandes.show');
        });

        // Registre des visiteurs.
        Route::middleware('permission:'.Permission::VisiteursGerer->value)->group(function () {
            Route::get('/visiteurs', VisiteurIndex::class)->name('visiteurs.index');
            Route::get('/visiteurs/{visiteur}/badge', [VisiteurController::class, 'badge'])->whereNumber('visiteur')->name('visiteurs.badge');
        });

        // Prospects et visites.
        Route::middleware('permission:'.Permission::ProspectsGerer->value)->group(function () {
            Route::get('/prospects', ProspectIndex::class)->name('prospects.index');
            Route::get('/prospects/visites', VisitesAgenda::class)->name('prospects.visites');
            Route::get('/prospects/{prospect}', ProspectShow::class)->whereNumber('prospect')->name('prospects.show');
        });

        // Référentiels.
        Route::get('/clients', ClientIndex::class)
            ->middleware('permission:'.Permission::ClientsVoir->value)
            ->name('clients.index');
        Route::get('/clients/{client}', ClientShow::class)
            ->middleware('permission:'.Permission::ClientsVoir->value)
            ->name('clients.show');

        Route::get('/contrats', ContratIndex::class)
            ->middleware('permission:'.Permission::ContratsVoir->value)
            ->name('contrats.index');

        Route::get('/formules', FormuleIndex::class)
            ->middleware('permission:'.Permission::FormulesVoir->value)
            ->name('formules.index');

        Route::get('/bureaux', BureauIndex::class)
            ->middleware('permission:'.Permission::BureauxVoir->value)
            ->name('bureaux.index');

        Route::get('/salles', SalleIndex::class)
            ->middleware('permission:'.Permission::BureauxVoir->value)
            ->name('salles.index');

        Route::get('/dossiers', DossierIndex::class)
            ->middleware('permission:'.Permission::ClientsVoir->value)
            ->name('dossiers.index');
        Route::get('/dossiers/pieces/{piece}', DossierPieceController::class)->name('dossiers.piece');

        Route::get('/courrier/envois', EnvoisIndex::class)
            ->middleware('permission:'.Permission::CourrierVoir->value)
            ->name('courrier.envois');
        Route::get('/courrier/fichiers/{fichier}', CourrierFichierController::class)->name('courrier.fichier');
        Route::get('/courrier', CourrierIndex::class)
            ->middleware('permission:'.Permission::CourrierVoir->value)
            ->name('courrier.index');

        // Facturation.
        Route::get('/factures', FactureIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('factures.index');
        Route::get('/factures/{facture}', FactureShow::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('factures.show');

        Route::get('/devis', DevisIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('devis.index');
        Route::get('/devis/{devis}', DevisShow::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('devis.show');

        // Documents : PDF et Word (droits vérifiés par les policies).
        Route::get('/factures/{facture}/telecharger/{format}', [DocumentController::class, 'facture'])
            ->whereIn('format', ['pdf', 'docx'])
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('factures.download');
        Route::get('/avis-echeance', AvisEcheanceIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('avis.index');
        Route::get('/avis-echeance/{avis}/telecharger/{format}', [DocumentController::class, 'avisEcheance'])
            ->whereIn('format', ['pdf', 'docx'])
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('avis.download');
        Route::get('/facturation-electronique', ElFatooraIndex::class)
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('elfatoora.index');
        Route::get('/facturation-electronique/{piece}/xml/{version}', [ElFatooraController::class, 'xml'])
            ->whereIn('version', ['depose', 'ttn'])
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('elfatoora.xml');
        Route::get('/avoirs/{avoir}/telecharger/{format}', [DocumentController::class, 'avoir'])
            ->whereIn('format', ['pdf', 'docx'])
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('avoirs.download');
        Route::get('/devis/{devis}/telecharger/{format}', [DocumentController::class, 'devis'])
            ->whereIn('format', ['pdf', 'docx'])
            ->middleware('permission:'.Permission::FacturesVoir->value)
            ->name('devis.download');
        Route::get('/contrats/{contrat}/signature/pdf', [SignatureController::class, 'contrat'])
            ->name('contrats.signature.pdf');
        Route::get('/avenants/{avenant}', AvenantDocument::class)->whereNumber('avenant')->name('avenants.document');
        Route::get('/avenants/{avenant}/telecharger/{format}', [DocumentController::class, 'avenant'])
            ->whereNumber('avenant')->whereIn('format', ['pdf', 'docx'])->name('avenants.download');
        Route::get('/avenants/{avenant}/signature/pdf', [SignatureController::class, 'avenant'])
            ->whereNumber('avenant')->name('avenants.signature.pdf');

        Route::get('/contrats/{contrat}/{type}', ContratDocument::class)
            ->whereIn('type', ['contrat', 'attestation', 'resiliation'])
            ->name('contrats.document');
        Route::get('/contrats/{contrat}/{type}/telecharger/{format}', [DocumentController::class, 'acte'])
            ->whereIn('type', ['contrat', 'attestation', 'resiliation'])
            ->whereIn('format', ['pdf', 'docx'])
            ->name('contrats.download');

        Route::get('/tresorerie/export-comptable', ExportComptable::class)
            ->middleware('permission:'.Permission::ComptabiliteExporter->value)
            ->name('comptabilite.export');

        Route::get('/coworking-flex', FlexIndex::class)
            ->middleware('permission:'.Permission::FlexPointer->value.'|'.Permission::FacturesVoir->value)
            ->name('flex.index');

        Route::get('/services', ServiceIndex::class)
            ->middleware('permission:'.Permission::ServicesVoir->value)
            ->name('services.index');

        Route::get('/relances', RelanceIndex::class)
            ->middleware('permission:'.Permission::RelancesGerer->value)
            ->name('relances.index');

        // Dépenses.
        Route::middleware('permission:'.Permission::DepensesVoir->value)->name('depenses.')->group(function () {
            Route::get('/depenses', DepenseIndex::class)->name('index');
            Route::get('/depenses/recurrentes', RecurrentesIndex::class)->name('recurrentes');
            Route::get('/depenses/fournisseurs', FournisseursIndex::class)->name('fournisseurs');
            Route::get('/depenses/budgets', BudgetsIndex::class)->name('budgets');
            Route::get('/depenses/retenues', RetenuesOpereesIndex::class)->name('retenues');
            Route::get('/depenses/tej', DeclarationTejIndex::class)->name('tej');
            Route::get('/depenses/retenues/{paiement}/attestation', [DepenseController::class, 'retenue'])->name('retenue-pdf');
            Route::get('/depenses/justificatifs/{fichier}', [DepenseController::class, 'fichier'])->name('fichier');
            Route::get('/depenses/{depense}', DepenseShow::class)->whereNumber('depense')->name('show');
        });

        // Trésorerie.
        Route::get('/tresorerie/journal', JournalCaisse::class)
            ->middleware('permission:'.Permission::JournauxVoir->value)
            ->name('journal.index');
        Route::get('/tresorerie/cheques-traites', EffetsIndex::class)
            ->middleware('permission:'.Permission::JournauxVoir->value)
            ->name('effets.index');
        Route::get('/tresorerie/retenues', RetenuesIndex::class)
            ->middleware('permission:'.Permission::JournauxVoir->value)
            ->name('retenues.index');
        Route::get('/tresorerie/paiements-en-ligne', PaiementsIndex::class)
            ->middleware('permission:'.Permission::JournauxVoir->value)
            ->name('paiements.index');
        Route::get('/tresorerie/depots-garantie', DepotsIndex::class)
            ->middleware('permission:'.Permission::JournauxVoir->value)
            ->name('depots.index');
        Route::get('/depots-garantie/{depot}/recu', [DocumentController::class, 'recuDepot'])->name('depots.recu');
        Route::get('/tresorerie/rapprochement', RapprochementIndex::class)
            ->middleware('permission:'.Permission::RapprochementGerer->value)
            ->name('rapprochement.index');
        Route::get('/tresorerie/rapprochement/{releve}', ReleveShow::class)
            ->middleware('permission:'.Permission::RapprochementGerer->value)
            ->name('rapprochement.show');

        Route::get('/parametres/charte', CharteEdit::class)
            ->middleware('permission:'.Permission::CharteGerer->value)
            ->name('charte.edit');

        Route::get('/parametres/modeles-documents', ModelesDocuments::class)
            ->middleware('permission:'.Permission::ModelesGerer->value)
            ->name('modeles.edit');

        Route::get('/parametres', EditCentre::class)
            ->middleware('permission:'.Permission::ParametresGerer->value)
            ->name('parametres');
        Route::get('/parametres/centre', EditCentre::class)
            ->middleware('permission:'.Permission::ParametresGerer->value)
            ->name('centre.edit');

        Route::middleware('permission:'.Permission::SauvegardesGerer->value)->group(function () {
            Route::get('/parametres/sauvegardes', Sauvegardes::class)->name('sauvegardes.index');
            Route::get('/parametres/sauvegardes/{sauvegarde}/telecharger', [SauvegardeController::class, 'telecharger'])
                ->name('sauvegardes.download');
            Route::get('/parametres/sauvegardes/destinations/{destination}/connecter', [SauvegardeController::class, 'connecter'])
                ->name('sauvegardes.connecter');
            Route::get('/parametres/sauvegardes/oauth', [SauvegardeController::class, 'retourOauth'])
                ->name('sauvegardes.oauth');
        });

        Route::get('/parametres/journal-audit', AuditIndex::class)
            ->middleware('permission:'.Permission::AuditVoir->value)
            ->name('audit.index');

        Route::get('/parametres/utilisateurs', UserIndex::class)
            ->middleware('permission:'.Permission::UtilisateursGerer->value)
            ->name('users.index');
    });

    // Portail client.
    Route::middleware('client')->prefix('portail')->name('portal.')->group(function () {
        Route::get('/', PortalHome::class)->name('home');
        Route::get('/factures', PortalFactures::class)->name('factures');
        Route::get('/devis', PortalDevis::class)->name('devis');
        Route::get('/avis', PortalAvis::class)->name('avis');
        Route::get('/salles', PortalSalles::class)->name('salles');
        Route::get('/dossier', PortalDossier::class)->name('dossier');
        Route::get('/courrier', PortalCourrier::class)->name('courrier');
        Route::get('/flex', PortalFlex::class)->name('flex');
        Route::get('/demandes', PortalDemandes::class)->name('demandes');
        Route::get('/visiteurs', PortalVisiteurs::class)->name('visiteurs');
        Route::get('/demandes/{demande}', PortalDemandeShow::class)->whereNumber('demande')->name('demandes.show');
        Route::post('/paiement/{type}/{id}', [PaiementController::class, 'payerPortail'])
            ->whereIn('type', ['facture', 'avis'])->whereNumber('id')->middleware('throttle:20,1')->name('payer');
        Route::get('/courrier/fichiers/{fichier}', CourrierFichierController::class)->name('courrier.fichier');
        Route::get('/dossier/pieces/{piece}', DossierPieceController::class)->name('dossier.piece');
        Route::get('/signature/{signature}', SignerContrat::class)->name('signature');
        Route::get('/signature/{signature}/pdf', [SignatureController::class, 'portail'])->name('signature.pdf');

        // Téléchargements : le scope du portail et les policies limitent aux pièces du client.
        Route::get('/factures/{facture}/telecharger/{format}', [DocumentController::class, 'facture'])
            ->whereIn('format', ['pdf'])->name('factures.download');
        Route::get('/devis/{devis}/telecharger/{format}', [DocumentController::class, 'devis'])
            ->whereIn('format', ['pdf'])->name('devis.download');
        Route::get('/avis/{avis}/telecharger/{format}', [DocumentController::class, 'avisEcheance'])
            ->whereIn('format', ['pdf'])->name('avis.download');
        Route::get('/depots-garantie/{depot}/recu', [DocumentController::class, 'recuDepot'])->name('depots.recu');
        Route::get('/avenants/{avenant}/telecharger/{format}', [DocumentController::class, 'avenant'])
            ->whereNumber('avenant')->whereIn('format', ['pdf'])->name('avenants.download');
        Route::get('/contrats/{contrat}/{type}/telecharger/{format}', [DocumentController::class, 'acte'])
            ->whereIn('type', ['contrat', 'attestation', 'resiliation'])->whereIn('format', ['pdf'])->name('contrats.download');
    });
});
