<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'directeur') {
    header('Location: ../auth/login.php');
    exit();
}

$message      = '';
$type_message = '';

// Chargement des chefs de projet disponibles
try {
    $stmt_chefs = $pdo->query("SELECT id, nom, prenom FROM utilisateurs WHERE role = 'chef_projet' AND statut = 'actif' ORDER BY nom ASC");
    $liste_chefs = $stmt_chefs->fetchAll();
} catch (Exception $e) {
    $liste_chefs = [];
}

// ---------- Traitement POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id_chef_assigne  = intval($_POST['id_chef_projet'] ?? 0);
    $code_projet      = trim($_POST['code_projet'] ?? '');
    $categorie        = $_POST['categorie'] ?? '';
    $titre            = trim($_POST['titre'] ?? '');
    $description      = trim($_POST['description'] ?? '');
    $localisation     = trim($_POST['localisation'] ?? '');
    $type             = $_POST['type'] ?? '';
    $priorite         = $_POST['priorite'] ?? '';
    $statut           = $_POST['statut'] ?? 'en_attente';
    $date_debut       = !empty($_POST['date_debut'])       ? $_POST['date_debut']       : null;
    $date_fin_prevue  = !empty($_POST['date_fin_prevue'])  ? $_POST['date_fin_prevue']  : null;
    $budget_prevu     = !empty($_POST['budget_prevu'])     ? (float)$_POST['budget_prevu'] : 0;

    $nom_prestataire  = trim($_POST['nom_prestataire'] ?? '');
    $ifu              = trim($_POST['ifu'] ?? '');
    $rccm             = trim($_POST['rccm'] ?? '');
    $domaine_activite = trim($_POST['domaine_activite'] ?? '');
    $telephone        = trim($_POST['telephone'] ?? '');
    $email            = trim($_POST['email'] ?? '');

    $phase_noms  = $_POST['phase_nom']   ?? [];
    $phase_poids = $_POST['phase_poids'] ?? [];
    $jalons_valides = [];
    for ($i = 0; $i < count($phase_noms); $i++) {
        $pnom   = trim($phase_noms[$i] ?? '');
        $ppoids = floatval($phase_poids[$i] ?? 0);
        if ($pnom !== '' && $ppoids > 0) {
            $jalons_valides[] = ['nom' => $pnom, 'poids' => $ppoids, 'ordre' => $i + 1];
        }
    }

    if (!$id_chef_assigne) {
        $message = "Veuillez sélectionner un chef de projet.";
        $type_message = 'danger';
    } elseif (empty($code_projet) || empty($titre) || empty($nom_prestataire)) {
        $message = "Code projet, intitulé et prestataire sont obligatoires.";
        $type_message = 'danger';
    } elseif (empty($jalons_valides)) {
        $message = "Veuillez définir au moins un jalon avec un poids valide.";
        $type_message = 'warning';
    } else {
        try {
            $pdo->beginTransaction();

            // Prestataire
            $stmt_check = $pdo->prepare("SELECT id_prestataire FROM prestataires WHERE ifu = ?");
            $stmt_check->execute([$ifu]);
            $prest_exist = $stmt_check->fetch();

            if ($prest_exist) {
                $id_prestataire = $prest_exist['id_prestataire'];
            } else {
                $pdo->prepare("INSERT INTO prestataires (nom_prestataire, ifu, rccm, domaine_activite, telephone, email)
                               VALUES (:nom, :ifu, :rccm, :domaine, :tel, :email)")
                    ->execute(['nom' => $nom_prestataire, 'ifu' => $ifu, 'rccm' => $rccm,
                               'domaine' => $domaine_activite, 'tel' => $telephone, 'email' => $email]);
                $id_prestataire = $pdo->lastInsertId();
            }

            // Projet — id_chef_projet = chef sélectionné par le directeur
            $pdo->prepare("INSERT INTO projets (code_projet, categorie, titre, description, localisation, type, priorite, statut,
                           date_debut, date_fin_prevue, budget_prevu, id_chef_projet, id_prestataire, nom_prestataire)
                           VALUES (:cp, :cat, :titre, :descr, :loc, :type, :prio, :statut,
                           :dd, :dfp, :budget, :chef, :prest, :nprest)")
                ->execute([
                    'cp' => $code_projet, 'cat' => $categorie, 'titre' => $titre, 'descr' => $description,
                    'loc' => $localisation, 'type' => $type, 'prio' => $priorite, 'statut' => $statut,
                    'dd' => $date_debut, 'dfp' => $date_fin_prevue, 'budget' => $budget_prevu,
                    'chef' => $id_chef_assigne, 'prest' => $id_prestataire, 'nprest' => $nom_prestataire
                ]);

            $id_projet_insere = (int)$pdo->lastInsertId();

            // Jalons
            $stmt_ph = $pdo->prepare("INSERT INTO projet_phases (id_projet, nom_phase, poids, ordre) VALUES (?,?,?,?)");
            foreach ($jalons_valides as $jalon) {
                $stmt_ph->execute([$id_projet_insere, $jalon['nom'], $jalon['poids'], $jalon['ordre']]);
            }

            $pdo->commit();

            // Notification au chef assigné
            $nom_directeur = trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''));
            ajouterNotification($pdo, $id_chef_assigne,
                "Projet assigné : " . $titre,
                "La Direction Générale ({$nom_directeur}) vous a confié ce projet · " . count($jalons_valides) . " jalon(s) définis",
                'assignation');

            // Notification pour le feed direction/admin
            ajouterNotification($pdo, $_SESSION['id'],
                "Projet créé : " . $titre,
                "{$nom_directeur} a créé et assigné le projet à un chef de projet",
                'creation');

            $message      = "Projet <strong>" . htmlspecialchars($titre) . "</strong> créé et assigné avec succès.";
            $type_message = 'success';

        } catch (Exception $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $message      = "Erreur SQL : " . $e->getMessage();
            $type_message = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Créer un Projet | Direction PAC</title>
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
            <span class="sidebar-brand-role">Direction Générale</span>
        </div>
    </div>
    <div class="sidebar-nav">
        <a href="dashboard.php" class="sidebar-link">
            <i class="bi bi-grid-fill s-icon"></i>
            <span class="s-label">Tableau de bord</span>
        </a>
        <a href="nouveau_projet.php" class="sidebar-link active">
            <i class="bi bi-folder-plus s-icon"></i>
            <span class="s-label">Créer un Projet</span>
            <span class="active-dot"></span>
        </a>
        <a href="gestion_budget.php" class="sidebar-link">
            <i class="bi bi-wallet2 s-icon"></i>
            <span class="s-label">Budget prévu</span>
        </a>
        <a href="rapport.php" class="sidebar-link">
            <i class="bi bi-file-earmark-bar-graph s-icon"></i>
            <span class="s-label">Rapports</span>
        </a>
    </div>
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="sidebar-avatar"><?= strtoupper(substr($_SESSION['prenom'] ?? 'D', 0, 1) . substr($_SESSION['nom'] ?? 'G', 0, 1)) ?></div>
            <span class="sidebar-user-name"><?= htmlspecialchars(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? '')) ?></span>
        </div>
        <a href="../auth/logout.php" class="btn-logout">
            <i class="bi bi-box-arrow-right"></i> Déconnexion
        </a>
    </div>
</nav>

<main class="main-content p-4">

    <div class="page-header">
        <a href="dashboard.php" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour au tableau de bord
        </a>
        <h1 class="page-title">Créer un Projet</h1>
        <p class="page-sub">Définissez le projet, ses jalons et désignez le chef de projet responsable.</p>
    </div>

    <?php if ($message): ?>
    <div class="alert alert-<?= $type_message ?> mb-4">
        <i class="bi bi-<?= $type_message === 'success' ? 'check-circle-fill' : ($type_message === 'warning' ? 'exclamation-circle' : 'exclamation-triangle-fill') ?>"></i>
        <?= $message ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="">

        <!-- Attribution -->
        <div class="form-section mb-4" style="border-left: 3px solid var(--c-primary);">
            <div class="form-section-header">
                <i class="bi bi-person-badge-fill"></i> Attribution du projet
            </div>
            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label">Chef de projet responsable <span style="color:var(--red);">*</span></label>
                    <?php if (empty($liste_chefs)): ?>
                    <div class="alert alert-warning" style="margin:0;">
                        <i class="bi bi-exclamation-circle"></i> Aucun chef de projet actif trouvé dans le système.
                    </div>
                    <?php else: ?>
                    <select name="id_chef_projet" class="form-select" required>
                        <option value="" disabled selected>— Sélectionnez un chef de projet —</option>
                        <?php foreach ($liste_chefs as $chef): ?>
                        <option value="<?= $chef['id'] ?>" <?= (isset($_POST['id_chef_projet']) && $_POST['id_chef_projet'] == $chef['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($chef['prenom'] . ' ' . $chef['nom']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <div style="font-size:0.75rem;color:var(--t-muted);margin-top:6px;">
                        <i class="bi bi-info-circle"></i> Ce chef recevra une notification et verra le projet dans son tableau de bord.
                    </div>
                    <?php endif; ?>
                </div>
                <div class="col-md-6 d-flex align-items-center">
                    <div style="background:var(--c-50);border:1px solid var(--c-150);border-radius:var(--r-md);padding:14px 18px;width:100%;">
                        <div style="font-size:0.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--t-muted);margin-bottom:6px;">Flux de travail</div>
                        <div style="font-size:0.8125rem;color:var(--t-secondary);line-height:1.6;">
                            <i class="bi bi-person-circle" style="color:var(--c-primary);"></i> <strong>Directeur</strong> crée &amp; assigne
                            <span style="color:var(--c-200);margin:0 6px;">→</span>
                            <i class="bi bi-person-workspace" style="color:var(--green);"></i> <strong>Chef</strong> évalue &amp; met à jour
                            <span style="color:var(--c-200);margin:0 6px;">→</span>
                            <i class="bi bi-eye" style="color:var(--yellow);"></i> <strong>Directeur</strong> supervise
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Informations générales -->
        <div class="form-section mb-4">
            <div class="form-section-header">
                <i class="bi bi-info-circle-fill"></i> Informations générales
            </div>
            <div class="row g-4">
                <div class="col-md-4">
                    <label class="form-label">Code Projet <span style="color:var(--red);">*</span></label>
                    <input type="text" name="code_projet" class="form-control" placeholder="ex: PAC-2025-001" required
                           value="<?= htmlspecialchars($_POST['code_projet'] ?? '') ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label">Intitulé du Projet <span style="color:var(--red);">*</span></label>
                    <input type="text" name="titre" class="form-control" placeholder="Nom complet du projet" required
                           value="<?= htmlspecialchars($_POST['titre'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Catégorie</label>
                    <select name="categorie" class="form-select">
                        <?php foreach (['Infrastructure portuaire','Bâtiment administratif','Équipement','Système informatique','Dragage','Voirie & réseaux','Autre'] as $cat): ?>
                        <option value="<?= $cat ?>" <?= (($_POST['categorie'] ?? '') === $cat) ? 'selected' : '' ?>><?= $cat ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Type</label>
                    <select name="type" class="form-select">
                        <?php foreach (['Construction','Réhabilitation','Extension','Maintenance','Acquisition','Étude & Conseil','Autre'] as $t): ?>
                        <option value="<?= $t ?>" <?= (($_POST['type'] ?? '') === $t) ? 'selected' : '' ?>><?= $t ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Localisation</label>
                    <input type="text" name="localisation" class="form-control" placeholder="Zone portuaire, quai…"
                           value="<?= htmlspecialchars($_POST['localisation'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Priorité</label>
                    <select name="priorite" class="form-select">
                        <?php foreach (['Critique','Haute','Moyenne','Faible'] as $p): ?>
                        <option value="<?= $p ?>" <?= (($_POST['priorite'] ?? 'Moyenne') === $p) ? 'selected' : '' ?>><?= $p ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Statut initial</label>
                    <select name="statut" class="form-select">
                        <option value="en_attente" <?= (($_POST['statut'] ?? 'en_attente') === 'en_attente') ? 'selected' : '' ?>>En attente</option>
                        <option value="en_cours"   <?= (($_POST['statut'] ?? '') === 'en_cours') ? 'selected' : '' ?>>En cours</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date de début</label>
                    <input type="date" name="date_debut" class="form-control"
                           value="<?= htmlspecialchars($_POST['date_debut'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Date de fin prévue</label>
                    <input type="date" name="date_fin_prevue" class="form-control"
                           value="<?= htmlspecialchars($_POST['date_fin_prevue'] ?? '') ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Budget prévu (F.CFA)</label>
                    <input type="number" name="budget_prevu" class="form-control" min="0" step="1000"
                           value="<?= htmlspecialchars($_POST['budget_prevu'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Description du projet</label>
                    <textarea name="description" class="form-control" rows="3" placeholder="Objectifs, contexte, périmètre…"><?= htmlspecialchars($_POST['description'] ?? '') ?></textarea>
                </div>
            </div>
        </div>

        <!-- Prestataire -->
        <div class="form-section mb-4">
            <div class="form-section-header">
                <i class="bi bi-building-fill"></i> Prestataire / Entreprise
            </div>
            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label">Nom du prestataire <span style="color:var(--red);">*</span></label>
                    <input type="text" name="nom_prestataire" class="form-control" placeholder="Raison sociale" required
                           value="<?= htmlspecialchars($_POST['nom_prestataire'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">IFU <span style="color:var(--red);">*</span></label>
                    <input type="text" name="ifu" class="form-control" placeholder="Identifiant fiscal"
                           value="<?= htmlspecialchars($_POST['ifu'] ?? '') ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">RCCM</label>
                    <input type="text" name="rccm" class="form-control"
                           value="<?= htmlspecialchars($_POST['rccm'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Domaine d'activité</label>
                    <input type="text" name="domaine_activite" class="form-control"
                           value="<?= htmlspecialchars($_POST['domaine_activite'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Téléphone</label>
                    <input type="tel" name="telephone" class="form-control"
                           value="<?= htmlspecialchars($_POST['telephone'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control"
                           value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                </div>
            </div>
        </div>

        <!-- Jalons -->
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

            <div id="jalonsContainer"></div>

            <div style="display:flex;align-items:center;justify-content:flex-end;gap:10px;margin-top:14px;padding-top:12px;border-top:1px solid var(--c-150);">
                <span style="font-size:0.8125rem;color:var(--t-muted);">Total :</span>
                <span id="totalDisplay" style="font-size:1rem;font-weight:800;color:var(--yellow);">0%</span>
                <span id="totalHint" style="font-size:0.75rem;color:var(--yellow);">↓ Incomplet</span>
            </div>
        </div>

        <div class="d-flex gap-3 justify-content-end">
            <a href="dashboard.php" class="btn btn-outline">Annuler</a>
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-send-fill"></i> Créer &amp; Assigner le projet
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
.jalon-num {
    width: 26px; height: 26px;
    border-radius: 50%;
    background: var(--c-primary-bg);
    color: var(--c-primary);
    font-size: 0.72rem;
    font-weight: 700;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
}
.jalon-fields { display: flex; align-items: center; gap: 10px; flex: 1; min-width: 0; }
.jalon-fields .form-control:first-child { flex: 1; }
.jalon-poids-wrap { display: flex; align-items: center; gap: 5px; }
.btn-rm-jalon {
    background: none; border: none; color: var(--t-muted);
    cursor: pointer; font-size: 0.9rem; padding: 4px 8px;
    border-radius: var(--r-sm); transition: color .15s, background .15s; flex-shrink: 0;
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

let rowIdx = 0;

function creerLigne(nom, poids) {
    rowIdx++;
    const div = document.createElement('div');
    div.className = 'jalon-row';
    div.innerHTML = `
        <input type="hidden" name="phase_id[]" value="0">
        <div class="jalon-num">${rowIdx}</div>
        <div class="jalon-fields">
            <input type="text" name="phase_nom[]" class="form-control" placeholder="Intitulé du jalon"
                   value="${escHtml(nom)}" required>
            <div class="jalon-poids-wrap">
                <input type="number" name="phase_poids[]" class="form-control poids-input"
                       min="1" max="100" step="0.5" placeholder="%" style="width:90px;"
                       value="${poids}" oninput="updateTotal()">
                <span style="font-size:0.8rem;color:var(--t-muted);">%</span>
            </div>
        </div>
        <button type="button" class="btn-rm-jalon" onclick="supprimerLigne(this)">
            <i class="bi bi-trash3"></i>
        </button>`;
    document.getElementById('jalonsContainer').appendChild(div);
    updateTotal();
}

function ajouterLigne() { creerLigne('', ''); }

function supprimerLigne(btn) {
    btn.closest('.jalon-row').remove();
    reindexNums();
    updateTotal();
}

function reindexNums() {
    document.querySelectorAll('#jalonsContainer .jalon-row').forEach((row, i) => {
        const num = row.querySelector('.jalon-num');
        if (num) { num.textContent = i + 1; }
    });
    rowIdx = document.querySelectorAll('#jalonsContainer .jalon-row').length;
}

function updateTotal() {
    let total = 0;
    document.querySelectorAll('.poids-input').forEach(inp => total += parseFloat(inp.value) || 0);
    const display = document.getElementById('totalDisplay');
    const hint    = document.getElementById('totalHint');
    display.textContent = total.toFixed(1) + '%';
    if (Math.abs(total - 100) < 0.1) {
        display.style.color = 'var(--green)'; hint.textContent = '✓ Parfait'; hint.style.color = 'var(--green)';
    } else if (total > 100) {
        display.style.color = 'var(--red)'; hint.textContent = '↑ Dépasse 100%'; hint.style.color = 'var(--red)';
    } else {
        display.style.color = 'var(--yellow)'; hint.textContent = '↓ Incomplet'; hint.style.color = 'var(--yellow)';
    }
}

function appliquerTemplate(key) {
    document.getElementById('jalonsContainer').innerHTML = '';
    rowIdx = 0;
    TEMPLATES[key].forEach(j => creerLigne(j.nom, j.poids));
}

function escHtml(str) {
    return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// Charger le modèle Infrastructure par défaut
appliquerTemplate('infrastructure');
</script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>
