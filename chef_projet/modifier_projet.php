<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$id_projet      = intval($_GET['id'] ?? 0);
$message_succes = '';
$message_erreur = '';

// Chargement du projet + prestataire (appartenant à ce chef uniquement)
try {
    $stmt = $pdo->prepare("SELECT p.*, pr.ifu, pr.rccm, pr.domaine_activite, pr.telephone AS prest_telephone, pr.email AS prest_email
                           FROM projets p
                           LEFT JOIN prestataires pr ON p.id_prestataire = pr.id_prestataire
                           WHERE p.id = :id AND p.id_chef_projet = :chef");
    $stmt->execute(['id' => $id_projet, 'chef' => $_SESSION['id']]);
    $projet = $stmt->fetch();
} catch (Exception $e) {
    $projet = null;
}

if (!$projet) {
    header('Location: dashboard.php');
    exit();
}

// Chargement des jalons existants
try {
    $stmt_ph = $pdo->prepare("SELECT * FROM projet_phases WHERE id_projet = :id ORDER BY ordre ASC");
    $stmt_ph->execute(['id' => $id_projet]);
    $phases_existantes = $stmt_ph->fetchAll();
} catch (Exception $e) {
    $phases_existantes = [];
}

// ---------- Traitement POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $titre           = trim($_POST['titre'] ?? '');
    $code_projet     = trim($_POST['code_projet'] ?? '');
    $categorie       = $_POST['categorie'] ?? '';
    $description     = trim($_POST['description'] ?? '');
    $localisation    = trim($_POST['localisation'] ?? '');
    $type            = $_POST['type'] ?? '';
    $priorite        = $_POST['priorite'] ?? '';
    $statut          = $_POST['statut'] ?? 'en_attente';
    $date_debut      = !empty($_POST['date_debut'])      ? $_POST['date_debut']      : null;
    $date_fin_prevue = !empty($_POST['date_fin_prevue']) ? $_POST['date_fin_prevue'] : null;
    $budget_prevu    = !empty($_POST['budget_prevu'])    ? (float)$_POST['budget_prevu'] : 0;

    $nom_prestataire  = trim($_POST['nom_prestataire'] ?? '');
    $ifu              = trim($_POST['ifu'] ?? '');
    $rccm             = trim($_POST['rccm'] ?? '');
    $domaine_activite = trim($_POST['domaine_activite'] ?? '');
    $telephone        = trim($_POST['telephone'] ?? '');
    $email            = trim($_POST['email'] ?? '');

    // Jalons soumis
    $phase_ids   = $_POST['phase_id']    ?? [];
    $phase_noms  = $_POST['phase_nom']   ?? [];
    $phase_poids = $_POST['phase_poids'] ?? [];

    $jalons_valides = [];
    foreach ($phase_noms as $i => $pnom) {
        $pnom   = trim($pnom);
        $ppoids = floatval($phase_poids[$i] ?? 0);
        $pid    = intval($phase_ids[$i] ?? 0);
        if ($pnom !== '' && $ppoids > 0) {
            $jalons_valides[] = ['id' => $pid, 'nom' => $pnom, 'poids' => $ppoids, 'ordre' => $i + 1];
        }
    }

    if (empty($titre) || empty($code_projet) || empty($nom_prestataire)) {
        $message_erreur = "Les champs titre, code projet et prestataire sont obligatoires.";
    } elseif (empty($jalons_valides)) {
        $message_erreur = "Veuillez conserver au moins un jalon valide.";
    } else {
        try {
            $pdo->beginTransaction();

            // Mise à jour projet
            $pdo->prepare("UPDATE projets SET code_projet=:cp, categorie=:cat, titre=:titre, description=:descr,
                           localisation=:loc, type=:type, priorite=:prio, statut=:statut,
                           date_debut=:dd, date_fin_prevue=:dfp, budget_prevu=:budget, nom_prestataire=:nprest
                           WHERE id=:id AND id_chef_projet=:chef")
                ->execute([
                    'cp' => $code_projet, 'cat' => $categorie, 'titre' => $titre, 'descr' => $description,
                    'loc' => $localisation, 'type' => $type, 'prio' => $priorite, 'statut' => $statut,
                    'dd' => $date_debut, 'dfp' => $date_fin_prevue, 'budget' => $budget_prevu,
                    'nprest' => $nom_prestataire, 'id' => $id_projet, 'chef' => $_SESSION['id']
                ]);

            // Mise à jour prestataire
            if ($projet['id_prestataire']) {
                $pdo->prepare("UPDATE prestataires SET nom_prestataire=:nom, ifu=:ifu, rccm=:rccm,
                               domaine_activite=:dom, telephone=:tel, email=:email
                               WHERE id_prestataire=:id")
                    ->execute(['nom' => $nom_prestataire, 'ifu' => $ifu, 'rccm' => $rccm,
                               'dom' => $domaine_activite, 'tel' => $telephone, 'email' => $email,
                               'id' => $projet['id_prestataire']]);
            }

            // --- Jalons ---
            // IDs soumis (existants)
            $ids_soumis    = array_filter(array_map(fn($j) => $j['id'], $jalons_valides));
            $ids_existants = array_column($phases_existantes, 'id');

            // Supprimer jalons retirés du formulaire (seulement s'ils ne sont pas complétés)
            foreach ($ids_existants as $eid) {
                if (!in_array($eid, $ids_soumis)) {
                    $pdo->prepare("DELETE FROM projet_phases WHERE id = ? AND id_projet = ? AND est_complete = 0")
                        ->execute([$eid, $id_projet]);
                }
            }

            // Mettre à jour ou insérer
            foreach ($jalons_valides as $jalon) {
                if ($jalon['id'] > 0 && in_array($jalon['id'], $ids_existants)) {
                    // Existant : mise à jour du nom et poids seulement
                    $pdo->prepare("UPDATE projet_phases SET nom_phase=?, poids=?, ordre=? WHERE id=? AND id_projet=?")
                        ->execute([$jalon['nom'], $jalon['poids'], $jalon['ordre'], $jalon['id'], $id_projet]);
                } else {
                    // Nouveau jalon
                    $pdo->prepare("INSERT INTO projet_phases (id_projet, nom_phase, poids, ordre) VALUES (?,?,?,?)")
                        ->execute([$id_projet, $jalon['nom'], $jalon['poids'], $jalon['ordre']]);
                }
            }

            $pdo->commit();

            // Recharger le projet et les phases
            $stmt->execute(['id' => $id_projet, 'chef' => $_SESSION['id']]);
            $projet = $stmt->fetch();
            $stmt_ph->execute(['id' => $id_projet]);
            $phases_existantes = $stmt_ph->fetchAll();

            $nom_chef = trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''));
            ajouterNotification($pdo, $_SESSION['id'],
                "Modification : " . $titre,
                "{$nom_chef} a mis à jour les informations du projet",
                'modification');

            $message_succes = "Projet mis à jour avec succès.";

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message_erreur = "Erreur : " . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modifier le Projet | DSI PAC</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.2/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/style.css?v=3">
    <link rel="stylesheet" href="../assets/css/sidebar.css?v=3">
</head>
<body>

<button class="sidebar-toggler" id="sidebarToggler"><i class="bi bi-list"></i></button>
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<nav class="sidebar">
    <div class="sidebar-logo-area">
        <img src="../assets/image/logo-pac.jpeg" alt="Logo PAC" class="sidebar-logo">
        <div class="sidebar-brand">
            <span class="sidebar-brand-name">PAC</span>
            <span class="sidebar-brand-role">Chef de Projet</span>
        </div>
    </div>
    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
        </a>
        <a href="nouveau_projet.php" class="sidebar-link">
            <i class="bi bi-folder-plus s-icon"></i>
            <span class="s-label">Nouveau Projet</span>
        </a>
        <a href="mettre_a_jour_evolution.php" class="sidebar-link">
            <i class="bi bi-pencil-square s-icon"></i>
            <span class="s-label">Évaluation</span>
        </a>
        <a href="historique_evolution.php" class="sidebar-link">
            <i class="bi bi-clock-history s-icon"></i>
            <span class="s-label">Historique Évolutions</span>
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'C', 0, 1) . substr($_SESSION['nom'] ?? 'P', 0, 1)) ?></div>
            <span class="sidebar-user-name"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></span>
        </div>
        <a href="../auth/logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Déconnexion
        </a>
    </div>
</nav>

<main class="main-content p-4">

    <div class="page-header">
        <a href="voir_projet.php?id_projet=<?= $id_projet ?>" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour à la fiche projet
        </a>
        <h1 class="page-title">Modifier le Projet</h1>
        <p class="page-sub"><?= htmlspecialchars($projet['code_projet']) ?> — <?= htmlspecialchars($projet['titre']) ?></p>
    </div>

    <?php if ($message_succes): ?>
    <div class="alert alert-success mb-4"><i class="bi bi-check-circle-fill"></i> <?= $message_succes ?></div>
    <?php endif; ?>
    <?php if ($message_erreur): ?>
    <div class="alert alert-danger mb-4"><i class="bi bi-exclamation-triangle-fill"></i> <?= $message_erreur ?></div>
    <?php endif; ?>

    <form method="POST" action="?id=<?= $id_projet ?>">

        <!-- Volet 1 : Informations générales -->
        <div class="form-section mb-4">
            <div class="form-section-header">
                <i class="bi bi-info-circle-fill"></i> Informations générales
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <label class="form-label">Code Projet <span style="color:var(--red);">*</span></label>
                    <input type="text" name="code_projet" class="form-control" required
                           value="<?= htmlspecialchars($projet['code_projet']) ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Intitulé du Projet <span style="color:var(--red);">*</span></label>
                    <input type="text" name="titre" class="form-control" required
                           value="<?= htmlspecialchars($projet['titre']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Catégorie</label>
                    <select name="categorie" class="form-select">
                        <?php foreach (['Infrastructure portuaire','Bâtiment administratif','Équipement','Système informatique','Dragage','Voirie & réseaux','Autre'] as $cat): ?>
                        <option value="<?= $cat ?>" <?= $projet['categorie'] === $cat ? 'selected' : '' ?>><?= $cat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Type</label>
                    <select name="type" class="form-select">
                        <?php foreach (['Construction','Réhabilitation','Extension','Maintenance','Acquisition','Étude & Conseil','Autre'] as $t): ?>
                        <option value="<?= $t ?>" <?= $projet['type'] === $t ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Localisation</label>
                    <input type="text" name="localisation" class="form-control"
                           value="<?= htmlspecialchars($projet['localisation'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Priorité</label>
                    <select name="priorite" class="form-select">
                        <?php foreach (['Critique','Haute','Moyenne','Faible'] as $p): ?>
                        <option value="<?= $p ?>" <?= $projet['priorite'] === $p ? 'selected' : '' ?>><?= $p ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Statut</label>
                    <select name="statut" class="form-select">
                        <?php foreach (['en_attente' => 'En attente', 'en_cours' => 'En cours', 'termine' => 'Terminé', 'suspendu' => 'Suspendu'] as $val => $lbl): ?>
                        <option value="<?= $val ?>" <?= $projet['statut'] === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date de début</label>
                    <input type="date" name="date_debut" class="form-control"
                           value="<?= htmlspecialchars($projet['date_debut'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date de fin prévue</label>
                    <input type="date" name="date_fin_prevue" class="form-control"
                           value="<?= htmlspecialchars($projet['date_fin_prevue'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Budget prévu (F.CFA)</label>
                    <input type="number" name="budget_prevu" class="form-control" min="0" step="1000"
                           value="<?= htmlspecialchars($projet['budget_prevu'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Description du projet</label>
                    <textarea name="description" class="form-control" rows="3"><?= htmlspecialchars($projet['description'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- Volet 2 : Prestataire -->
        <div class="form-section mb-4">
            <div class="form-section-header">
                <i class="bi bi-building-fill"></i> Prestataire / Entreprise
            </div>
            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label">Nom du prestataire <span style="color:var(--red);">*</span></label>
                    <input type="text" name="nom_prestataire" class="form-control" required
                           value="<?= htmlspecialchars($projet['nom_prestataire'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">IFU <span style="color:var(--red);">*</span></label>
                    <input type="text" name="ifu" class="form-control"
                           value="<?= htmlspecialchars($projet['ifu'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">RCCM</label>
                    <input type="text" name="rccm" class="form-control"
                           value="<?= htmlspecialchars($projet['rccm'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Domaine d'activité</label>
                    <input type="text" name="domaine_activite" class="form-control"
                           value="<?= htmlspecialchars($projet['domaine_activite'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone</label>
                    <input type="tel" name="telephone" class="form-control"
                           value="<?= htmlspecialchars($projet['prest_telephone'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($projet['prest_email'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- Volet 3 : Jalons -->
        <div class="form-section mb-4">
            <div class="form-section-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span><i class="bi bi-diagram-3-fill"></i> Jalons du projet</span>
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" class="btn btn-ghost btn-sm" onclick="appliquerTemplate('infrastructure')">
                        <i class="bi bi-building"></i> Modèle Infrastructure
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" onclick="appliquerTemplate('attribution')">
                        <i class="bi bi-clipboard-check"></i> Modèle Attribution
                    </button>
                    <button type="button" class="btn btn-outline btn-sm" onclick="ajouterLigne()">
                        <i class="bi bi-plus-lg"></i> Ajouter un jalon
                    </button>
                </div>
            </div>

            <div style="background:var(--c-50);border-radius:var(--r-md);padding:12px 16px;margin-bottom:14px;font-size:0.8125rem;color:var(--t-muted);display:flex;align-items:center;gap:8px;">
                <i class="bi bi-lock-fill" style="color:var(--yellow);"></i>
                Les jalons <strong style="color:var(--t-primary);">déjà validés</strong> ne peuvent pas être supprimés (leur nom et poids restent éditables).
            </div>

            <div id="jalonsContainer">
                <?php foreach ($phases_existantes as $idx => $ph):
                    $locked = (bool)$ph['est_complete'];
                ?>
                <div class="jalon-row <?= $locked ? 'locked' : '' ?>" data-id="<?= $ph['id'] ?>">
                    <input type="hidden" name="phase_id[]" value="<?= $ph['id'] ?>">
                    <div class="jalon-num"><?= $idx + 1 ?></div>
                    <div class="jalon-fields">
                        <input type="text" name="phase_nom[]" class="form-control" placeholder="Nom du jalon"
                               value="<?= htmlspecialchars($ph['nom_phase']) ?>" required>
                        <div class="jalon-poids-wrap">
                            <input type="number" name="phase_poids[]" class="form-control poids-input"
                                   min="1" max="100" step="0.5" placeholder="%" style="width:90px;"
                                   value="<?= $ph['poids'] ?>" oninput="updateTotal()">
                            <span style="font-size:0.8rem;color:var(--t-muted);">%</span>
                        </div>
                    </div>
                    <?php if ($locked): ?>
                    <div class="jalon-status" title="Jalon complété — <?= date('d/m/Y', strtotime($ph['date_completion'])) ?>">
                        <i class="bi bi-check-circle-fill" style="color:var(--green);font-size:1rem;"></i>
                    </div>
                    <?php else: ?>
                    <button type="button" class="btn-rm-jalon" onclick="supprimerLigne(this)" title="Supprimer ce jalon">
                        <i class="bi bi-trash3"></i>
                    </button>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-top:12px;padding-top:12px;border-top:1px solid var(--c-150);">
                <span style="font-size:0.8125rem;color:var(--t-muted);">Total :</span>
                <span id="totalDisplay" style="font-size:1rem;font-weight:800;">0%</span>
                <span id="totalHint" style="font-size:0.75rem;"></span>
            </div>
        </div>

        <div class="d-flex gap-3 justify-content-end">
            <a href="voir_projet.php?id_projet=<?= $id_projet ?>" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-check-lg"></i> Enregistrer les modifications
            </button>
        </div>

    </form>
</main>

<style>
.jalon-row {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 10px 0;
    border-bottom: 1px solid var(--c-100);
}
.jalon-row:last-child { border-bottom: none; }
.jalon-row.locked { opacity: .85; }
.jalon-num {
    width: 26px; height: 26px;
    border-radius: 50%;
    background: var(--c-100);
    color: var(--t-muted);
    font-size: 0.72rem;
    font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.jalon-fields {
    display: flex;
    align-items: center;
    gap: 10px;
    flex: 1;
    min-width: 0;
}
.jalon-fields .form-control:first-child { flex: 1; }
.jalon-poids-wrap { display: flex; align-items: center; gap: 5px; }
.jalon-status { padding: 0 6px; }
.btn-rm-jalon {
    background: none;
    border: none;
    color: var(--t-muted);
    cursor: pointer;
    font-size: 0.9rem;
    padding: 4px 8px;
    border-radius: var(--r-sm);
    transition: color .15s, background .15s;
    flex-shrink: 0;
}
.btn-rm-jalon:hover { color: var(--red); background: var(--red-light); }
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<script>
const TEMPLATES = {
    infrastructure: [
        { nom: "Études préliminaires & conception", poids: 10 },
        { nom: "Dossier d'appel d'offres & attribution du marché", poids: 5 },
        { nom: "Mobilisation & installation de chantier", poids: 10 },
        { nom: "Gros œuvre / Travaux principaux", poids: 35 },
        { nom: "Second œuvre & équipements", poids: 20 },
        { nom: "Finitions & aménagements", poids: 10 },
        { nom: "Réception provisoire & levée des réserves", poids: 7 },
        { nom: "Réception définitive & clôture administrative", poids: 3 }
    ],
    attribution: [
        { nom: "Identification du besoin & cahier des charges", poids: 15 },
        { nom: "Lancement de l'appel d'offres", poids: 10 },
        { nom: "Réception & analyse des offres", poids: 20 },
        { nom: "Négociation & sélection du prestataire", poids: 15 },
        { nom: "Rédaction & signature du contrat", poids: 15 },
        { nom: "Suivi & contrôle de l'exécution du marché", poids: 15 },
        { nom: "Réception & validation des livrables", poids: 10 }
    ]
};

function creerLigne(nom, poids, id) {
    const container = document.getElementById('jalonsContainer');
    const idx = container.querySelectorAll('.jalon-row').length + 1;
    const div = document.createElement('div');
    div.className = 'jalon-row';
    div.innerHTML = `
        <input type="hidden" name="phase_id[]" value="${id || 0}">
        <div class="jalon-num">${idx}</div>
        <div class="jalon-fields">
            <input type="text" name="phase_nom[]" class="form-control" placeholder="Nom du jalon" value="${escHtml(nom)}" required>
            <div class="jalon-poids-wrap">
                <input type="number" name="phase_poids[]" class="form-control poids-input"
                       min="1" max="100" step="0.5" placeholder="%" style="width:90px;"
                       value="${poids}" oninput="updateTotal()">
                <span style="font-size:0.8rem;color:var(--t-muted);">%</span>
            </div>
        </div>
        <button type="button" class="btn-rm-jalon" onclick="supprimerLigne(this)" title="Supprimer">
            <i class="bi bi-trash3"></i>
        </button>`;
    container.appendChild(div);
    updateNums();
    updateTotal();
}

function ajouterLigne() { creerLigne('', '', 0); }

function supprimerLigne(btn) {
    btn.closest('.jalon-row').remove();
    updateNums();
    updateTotal();
}

function updateNums() {
    document.querySelectorAll('#jalonsContainer .jalon-row').forEach((row, i) => {
        const num = row.querySelector('.jalon-num');
        if (num) num.textContent = i + 1;
    });
}

function updateTotal() {
    let total = 0;
    document.querySelectorAll('.poids-input').forEach(inp => { total += parseFloat(inp.value) || 0; });
    const display = document.getElementById('totalDisplay');
    const hint    = document.getElementById('totalHint');
    display.textContent = total.toFixed(1) + '%';
    if (Math.abs(total - 100) < 0.1) {
        display.style.color = 'var(--green)';
        hint.textContent = '✓ Parfait';
        hint.style.color = 'var(--green)';
    } else if (total > 100) {
        display.style.color = 'var(--red)';
        hint.textContent = '↑ Dépasse 100%';
        hint.style.color = 'var(--red)';
    } else {
        display.style.color = 'var(--yellow)';
        hint.textContent = '↓ Incomplet';
        hint.style.color = 'var(--yellow)';
    }
}

function appliquerTemplate(key) {
    if (!confirm('Remplacer les jalons non complétés par le modèle "' + key + '" ?')) return;
    // Supprimer les jalons non verrouillés
    document.querySelectorAll('#jalonsContainer .jalon-row:not(.locked)').forEach(r => r.remove());
    TEMPLATES[key].forEach(j => creerLigne(j.nom, j.poids, 0));
    updateNums();
    updateTotal();
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

updateTotal();
</script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>
