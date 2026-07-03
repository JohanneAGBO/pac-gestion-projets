<?php
session_start();
require_once '../config/connexion.php';
require_once '../vendor/autoload.php'; 

use Dompdf\Dompdf;
use Dompdf\Options;

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'directeur') { die("Accès refusé."); }
if (!isset($_GET['id']) || empty($_GET['id'])) { die("ID Projet requis."); }

$id_projet = intval($_GET['id']);

// Récupération du projet
$stmt = $pdo->prepare("SELECT * FROM projets WHERE id = :id"); 
$stmt = $pdo->prepare("SELECT * FROM projets WHERE id = :id");
$stmt->execute(['id' => $id_projet]);
$projet = $stmt->fetch();

if (!$projet) { die("Projet introuvable."); }

// Récupération de l'historique
$stmt_evo = $pdo->prepare("SELECT * FROM evolution_projets WHERE id_projet = :id ORDER BY date_mise_a_jour DESC");
$stmt_evo->execute(['id' => $id_projet]);
$evolutions = $stmt_evo->fetchAll();


$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        body { font-family: "Helvetica", sans-serif; color: #333; font-size: 13px; }
        .header { text-align: center; border-bottom: 2px solid #1e3a8a; padding-bottom: 12px; margin-bottom: 25px; }
        .title { font-size: 20px; color: #1e3a8a; font-weight: bold; text-transform: uppercase; margin-top: 5px; }
        .section { font-size: 13px; font-weight: bold; color: #1e3a8a; border-bottom: 1px solid #cbd5e1; padding-bottom: 4px; margin-top: 20px; margin-bottom: 10px; text-transform: uppercase; }
        .info-table { width: 100%; margin-bottom: 15px; }
        .info-table td { padding: 6px 0; }
        .bold { font-weight: bold; color: #1e293b; }
        .desc { background-color: #f8fafc; padding: 15px; border-left: 4px solid #1e3a8a; text-align: justify; color: #475569; }
        .evo-table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        .evo-table th { background-color: #1e3a8a; color: white; padding: 8px; text-align: left; font-size: 11px; }
        .evo-table td { border-bottom: 1px solid #e2e8f0; padding: 8px; font-size: 11px; }
        .footer { position: fixed; bottom: 0; width: 100%; text-align: center; font-size: 9px; color: #94a3b8; border-top: 1px solid #e2e8f0; padding-top: 4px; }
    </style>
</head>
<body>

    <div class="header">
        <div style="font-size: 12px; font-weight: bold; color: #64748b; letter-spacing: 1px;">PORT AUTONOME DE COTONOU</div>
        <div class="title">Rapport de Synthèse d\'Infrastructure</div>
    </div>

    <div class="section">1. Fiche d\'identification</div>
    <table class="info-table">
        <tr>
            <td style="width: 20%;">Code Projet :</td>
            <td class="bold" style="width: 30%;">' . htmlspecialchars($projet['code_projet']) . '</td>
            <td style="width: 20%;">Statut :</td>
            <td class="bold" style="width: 30%; text-transform: uppercase;">' . htmlspecialchars($projet['statut']) . '</td>
        </tr>
        <tr>
            <td>Désignation :</td>
            <td class="bold" colspan="3">' . htmlspecialchars($projet['titre']) . '</td>
        </tr>
        <tr>
            <td>Catégorie :</td>
            <td class="bold">' . htmlspecialchars($projet['categorie']) . '</td>
            <td>Priorité :</td>
            <td class="bold">' . htmlspecialchars($projet['priorite']) . '</td>
        </tr>
    </table>

    <div class="section">2. Données Financières & Calendrier</div>
    <table class="info-table">
        <tr>
            <td style="width: 20%;">Budget Alloué :</td>
            <td class="bold" style="width: 30%; color: #10b981;">' . number_format($projet['budget_prevu'], 0, ',', ' ') . ' F.CFA</td>
            <td style="width: 20%;">Localisation :</td>
            <td class="bold" style="width: 30%;">' . htmlspecialchars($projet['localisation'] ?? 'Zone Portuaire') . '</td>
        </tr>
        <tr>
            <td>Date Lancement :</td>
            <td class="bold">' . date('d/m/Y', strtotime($projet['date_debut'])) . '</td>
            <td>Fin Contractuelle :</td>
            <td class="bold">' . date('d/m/Y', strtotime($projet['date_fin_prevue'])) . '</td>
        </tr>
        <tr>
            <td>Contractant :</td>
            <td class="bold" colspan="3">' . htmlspecialchars($projet['nom_prestataire'] ?? 'Non spécifié') . '</td>
        </tr>
    </table>

    <div class="section">3. Objectifs & Consistance des travaux</div>
    <div class="desc">' . nl2br(htmlspecialchars($projet['description'])) . '</div>

    <div class="section">4. Historique d\'exécution technique</div>
    <table class="evo-table">
        <thead>
            <tr>
                <th style="width: 20%;">Date de suivi</th>
                <th style="width: 25%;">Étape validée</th>
                <th style="width: 15%;">Taux (%)</th>
                <th style="width: 40%;">Observations</th>
            </tr>
        </thead>
        <tbody>';
        if(!empty($evolutions)) {
            foreach($evolutions as $evo) {
                $html .= '
                <tr>
                    <td>' . date('d/m/Y H:i', strtotime($evo['date_mise_a_jour'])) . '</td>
                    <td>' . htmlspecialchars($evo['etape_actuelle']) . '</td>
                    <td class="bold" style="color: #1e3a8a;">' . $evo['pourcentage_avancement'] . '%</td>
                    <td>' . htmlspecialchars($evo['description_evolution'] ?? 'RAS') . '</td>
                </tr>';
            }
        } else {
            $html .= '<tr><td colspan="4" style="text-align:center; color:#94a3b8;">Aucun point de situation technique enregistré.</td></tr>';
        }
$html .= '
        </tbody>
    </table>

    <div class="footer">
        Document officiel généré par le Système d\'Information du PAC le ' . date('d/m/Y à H:i') . '.
    </div>

<?php include '../includes/notif_bell.php'; ?>
</body>
</html>';

// Initialisation Dompdf
$options = new Options();
$options->set('isHtml5ParserEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();

// Envoi direct du fichier au navigateur
$dompdf->stream("Rapport_PAC_".$projet['code_projet'].".pdf", array("Attachment" => false));
