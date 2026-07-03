<?php
session_start();
require_once '../config/connexion.php';

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'chef_projet') {
    header('Location: ../auth/login.php');
    exit();
}

$id_chef_connecte = $_SESSION['id'] ?? null;
$id_projet        = $_GET['id_projet'] ?? null;
$projet           = null;
$liste_projets    = [];
$phases           = [];
$message_succes   = '';
$message_erreur   = '';

// Liste des projets du chef
try {
    $stmt_liste = $pdo->prepare("SELECT id, code_projet, titre FROM projets WHERE id_chef_projet = :id_chef ORDER BY id DESC");
    $stmt_liste->execute(['id_chef' => $id_chef_connecte]);
    $liste_projets = $stmt_liste->fetchAll();
} catch (Exception $e) { $message_erreur = "Erreur liste : " . $e->getMessage(); }

// Chargement du projet sélectionné + ses jalons
if ($id_projet) {
    try {
        $stmt = $pdo->prepare("SELECT id, titre, statut, date_fin_reelle FROM projets WHERE id = :id AND id_chef_projet = :chef");
        $stmt->execute(['id' => $id_projet, 'chef' => $id_chef_connecte]);
        $projet = $stmt->fetch();
    } catch (Exception $e) { $message_erreur = "Erreur projet : " . $e->getMessage(); }

    if ($projet) {
        try {
            $stmt_ph = $pdo->prepare("SELECT * FROM projet_phases WHERE id_projet = :id ORDER BY ordre ASC");
            $stmt_ph->execute(['id' => $id_projet]);
            $phases = $stmt_ph->fetchAll();
        } catch (Exception $e) { $message_erreur = "Erreur phases : " . $e->getMessage(); }
    }
}

// ---------- Traitement du formulaire ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $id_projet && $projet) {
    $phases_cochees  = array_map('intval', $_POST['phases_completes'] ?? []);
    $statut          = $_POST['statut'];
    $etape_actuelle  = $_POST['etape_actuelle'];
    $description     = $_POST['description_evolution'];
    $difficultes     = !empty($_POST['difficultes_rencontrees']) ? $_POST['difficultes_rencontrees'] : null;
    $date_fin_reelle = !empty($_POST['date_fin_reelle']) ? $_POST['date_fin_reelle'] : null;

    try {
        $pdo->beginTransaction();

        // Mise à jour des jalons
        $now = date('Y-m-d H:i:s');
        foreach ($phases as $phase) {
            $est_complete = in_array((int)$phase['id'], $phases_cochees) ? 1 : 0;
            $pdo->prepare("UPDATE projet_phases SET est_complete = :ec, date_completion = :dc WHERE id = :id")
                ->execute(['ec' => $est_complete, 'dc' => $est_complete ? $now : null, 'id' => $phase['id']]);
        }

        // Calcul automatique du pourcentage
        $total_poids   = array_sum(array_column($phases, 'poids'));
        $poids_complet = 0;
        foreach ($phases as $ph) {
            if (in_array((int)$ph['id'], $phases_cochees)) $poids_complet += $ph['poids'];
        }
        $pourcentage = $total_poids > 0 ? (int)round(($poids_complet / $total_poids) * 100) : 0;

        // Insertion de l'évolution
        $pdo->prepare("INSERT INTO evolution_projets (id_projet, pourcentage_avancement, statut, etape_actuelle,
                       description_evolution, date_fin_reelle, difficultes_rencontrees)
                       VALUES (:id_p, :pourcent, :statut, :etape, :descr, :date_reelle, :diff)")
            ->execute([
                'id_p' => $id_projet, 'pourcent' => $pourcentage, 'statut' => $statut,
                'etape' => $etape_actuelle, 'descr' => $description,
                'date_reelle' => $date_fin_reelle, 'diff' => $difficultes
            ]);

        $id_evolution = (int)$pdo->lastInsertId();

        // Mise à jour statut projet
        $pdo->prepare("UPDATE projets SET statut = :statut, date_fin_reelle = :date_reelle WHERE id = :id_p")
            ->execute(['statut' => $statut, 'date_reelle' => $date_fin_reelle, 'id_p' => $id_projet]);

        $pdo->commit();

        // ---------- Upload des fichiers (hors transaction) ----------
        $erreurs_upload = [];
        $taille_max     = 8 * 1024 * 1024; // 8 Mo
        $types_photos   = ['image/jpeg', 'image/png', 'image/webp', 'image/jpg'];
        $types_factures = ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg'];

        $stmt_doc = $pdo->prepare("INSERT INTO evolution_documents (id_evolution, id_projet, type_doc, nom_fichier, nom_original)
                                   VALUES (:id_evo, :id_proj, :type, :nom, :original)");

        // Photos
        if (!empty($_FILES['photos']['name'][0])) {
            foreach ($_FILES['photos']['tmp_name'] as $i => $tmp) {
                if ($_FILES['photos']['error'][$i] !== UPLOAD_ERR_OK) continue;
                if ($_FILES['photos']['size'][$i] > $taille_max) {
                    $erreurs_upload[] = $_FILES['photos']['name'][$i] . " dépasse 8 Mo";
                    continue;
                }
                $mime = mime_content_type($tmp);
                if (!in_array($mime, $types_photos)) {
                    $erreurs_upload[] = $_FILES['photos']['name'][$i] . " : format non accepté (JPG/PNG/WebP)";
                    continue;
                }
                $ext      = pathinfo($_FILES['photos']['name'][$i], PATHINFO_EXTENSION);
                $nom      = 'photo_' . $id_evolution . '_' . $i . '_' . uniqid() . '.' . strtolower($ext);
                $dest     = '../uploads/photos/' . $nom;
                if (move_uploaded_file($tmp, $dest)) {
                    $stmt_doc->execute(['id_evo' => $id_evolution, 'id_proj' => $id_projet,
                                        'type' => 'photo', 'nom' => $nom,
                                        'original' => $_FILES['photos']['name'][$i]]);
                }
            }
        }

        // Factures
        if (!empty($_FILES['factures']['name'][0])) {
            foreach ($_FILES['factures']['tmp_name'] as $i => $tmp) {
                if ($_FILES['factures']['error'][$i] !== UPLOAD_ERR_OK) continue;
                if ($_FILES['factures']['size'][$i] > $taille_max) {
                    $erreurs_upload[] = $_FILES['factures']['name'][$i] . " dépasse 8 Mo";
                    continue;
                }
                $mime = mime_content_type($tmp);
                if (!in_array($mime, $types_factures)) {
                    $erreurs_upload[] = $_FILES['factures']['name'][$i] . " : format non accepté (PDF/JPG/PNG)";
                    continue;
                }
                $ext  = pathinfo($_FILES['factures']['name'][$i], PATHINFO_EXTENSION);
                $nom  = 'facture_' . $id_evolution . '_' . $i . '_' . uniqid() . '.' . strtolower($ext);
                $dest = '../uploads/factures/' . $nom;
                if (move_uploaded_file($tmp, $dest)) {
                    $stmt_doc->execute(['id_evo' => $id_evolution, 'id_proj' => $id_projet,
                                        'type' => 'facture', 'nom' => $nom,
                                        'original' => $_FILES['factures']['name'][$i]]);
                }
            }
        }

        // Recharger phases
        $stmt_ph2 = $pdo->prepare("SELECT * FROM projet_phases WHERE id_projet = :id ORDER BY ordre ASC");
        $stmt_ph2->execute(['id' => $id_projet]);
        $phases = $stmt_ph2->fetchAll();
        $projet['statut'] = $statut;

        $msg_upload = empty($erreurs_upload) ? '' : ' (' . implode(', ', $erreurs_upload) . ')';
        $message_succes = "Évolution enregistrée — Taux : <strong>{$pourcentage}%</strong>{$msg_upload}";

        $nom_chef = trim(($_SESSION['prenom'] ?? '') . ' ' . ($_SESSION['nom'] ?? ''));
        ajouterNotification($pdo, $_SESSION['id'],
            "Mise à jour : " . $projet['titre'],
            "{$nom_chef} a enregistré une évolution · Avancement : {$pourcentage}%",
            'mise_a_jour');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $message_erreur = "Erreur SQL : " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Évaluation du Projet | DSI PAC</title>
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
        <a href="mettre_a_jour_evolution.php" class="sidebar-link active">
            <i class="bi bi-pencil-square s-icon"></i>
            <span class="s-label">Évaluation</span>
            <span class="active-dot"></span>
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
        <?php if ($projet): ?>
        <a href="voir_projet.php?id_projet=<?= $projet['id'] ?>" class="breadcrumb-link">
            <i class="bi bi-arrow-left"></i> Retour à la fiche projet
        </a>
        <?php endif; ?>
        <h1 class="page-title">Évaluation de Projet</h1>
        <p class="page-sub">Cochez les jalons, ajoutez photos et factures — le taux est calculé automatiquement.</p>
    </div>

    <!-- Sélecteur -->
    <div class="form-section mb-4">
        <label class="form-label">Sélectionnez le projet à évaluer</label>
        <form method="GET" action="" class="d-flex gap-2">
            <select name="id_projet" class="form-select" required>
                <option value="" disabled <?= !$id_projet ? 'selected' : '' ?>>— Choisissez un projet —</option>
                <?php foreach ($liste_projets as $l): ?>
                    <option value="<?= $l['id'] ?>" <?= ($id_projet == $l['id']) ? 'selected' : '' ?>>
                        [#<?= htmlspecialchars($l['code_projet'] ?? $l['id']) ?>] <?= htmlspecialchars($l['titre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-primary" style="white-space:nowrap;">
                <i class="bi bi-arrow-right-circle"></i> Charger
            </button>
        </form>
    </div>

    <?php if (!empty($message_succes)): ?>
        <div class="alert alert-success mb-4"><i class="bi bi-check-circle-fill"></i> <?= $message_succes ?></div>
    <?php endif; ?>
    <?php if (!empty($message_erreur)): ?>
        <div class="alert alert-danger mb-4"><i class="bi bi-exclamation-triangle-fill"></i> <?= $message_erreur ?></div>
    <?php endif; ?>

    <?php if ($projet): ?>
    <?php if (empty($phases)): ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-circle"></i>
            Ce projet n'a pas de jalons définis. Veuillez les renseigner lors de la création du projet (Volet 4).
        </div>
    <?php else: ?>

    <form action="?id_projet=<?= $id_projet ?>" method="POST" enctype="multipart/form-data">

        <!-- Jalons -->
        <div class="pac-card mb-4">
            <div class="pac-card-header">
                <div>
                    <h5 class="pac-card-title"><i class="bi bi-diagram-3"></i> Jalons du projet</h5>
                    <p style="font-size:0.8125rem;color:var(--t-muted);margin:3px 0 0;"><?= htmlspecialchars($projet['titre']) ?></p>
                </div>
                <div style="text-align:right;">
                    <div style="font-size:0.6875rem;font-weight:700;text-transform:uppercase;letter-spacing:.8px;color:var(--t-muted);">Taux calculé</div>
                    <div id="pctDisplay" style="font-size:1.8rem;font-weight:800;color:var(--c-primary);line-height:1;">0%</div>
                </div>
            </div>
            <div style="padding:0 22px 4px;">
                <div class="progress" style="height:8px;">
                    <div class="progress-bar" id="pctBar" style="width:0%;transition:width .4s ease;"></div>
                </div>
            </div>
            <div class="pac-card-body" style="padding-top:14px;">
                <?php $total_poids_affich = array_sum(array_column($phases, 'poids')); ?>
                <div style="display:flex;flex-direction:column;gap:8px;">
                <?php foreach ($phases as $idx => $ph): ?>
                    <label style="display:flex;align-items:center;gap:14px;padding:12px 16px;border-radius:var(--r-md);border:1.5px solid <?= $ph['est_complete'] ? 'var(--green-ring)' : 'var(--c-200)' ?>;cursor:pointer;transition:all .15s;background:<?= $ph['est_complete'] ? 'var(--green-light)' : 'var(--bg-card)' ?>;">
                        <input type="checkbox"
                               name="phases_completes[]"
                               value="<?= $ph['id'] ?>"
                               data-poids="<?= $ph['poids'] ?>"
                               <?= $ph['est_complete'] ? 'checked' : '' ?>
                               onchange="recalcPct()"
                               style="width:18px;height:18px;accent-color:var(--c-primary);flex-shrink:0;cursor:pointer;">
                        <div style="flex:1;min-width:0;">
                            <div style="font-weight:600;font-size:0.875rem;color:var(--t-primary);">
                                <span style="color:var(--t-muted);font-size:0.75rem;margin-right:6px;"><?= $idx + 1 ?>.</span>
                                <?= htmlspecialchars($ph['nom_phase']) ?>
                            </div>
                            <?php if ($ph['est_complete'] && $ph['date_completion']): ?>
                            <div style="font-size:0.75rem;color:var(--green);margin-top:2px;">
                                <i class="bi bi-check-circle-fill"></i> Complété le <?= date('d/m/Y', strtotime($ph['date_completion'])) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <span class="badge-pill <?= $ph['est_complete'] ? 'bp-green' : 'bp-gray' ?>" style="flex-shrink:0;">
                            <span class="dot"></span><?= $ph['poids'] ?>%
                        </span>
                    </label>
                <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Photos & Factures -->
        <div class="row g-4 mb-4">

            <!-- Photos -->
            <div class="col-md-6">
                <div class="pac-card h-100" style="gap:0;">
                    <div class="pac-card-header">
                        <h5 class="pac-card-title"><i class="bi bi-camera-fill"></i> Photos du chantier</h5>
                        <span class="badge-pill bp-indigo"><span class="dot"></span>Optionnel</span>
                    </div>
                    <div class="pac-card-body">
                        <p style="font-size:0.8125rem;color:var(--t-muted);margin-bottom:14px;">
                            Joignez des photos de l'avancement du chantier (JPG, PNG, WebP — max 8 Mo chacune).
                        </p>
                        <div id="photoZone" class="drop-zone" onclick="document.getElementById('inputPhotos').click()">
                            <i class="bi bi-cloud-arrow-up" style="font-size:2rem;color:var(--t-muted);opacity:.5;"></i>
                            <div style="font-size:0.875rem;font-weight:600;color:var(--t-secondary);margin-top:8px;">Cliquer pour sélectionner</div>
                            <div style="font-size:0.75rem;color:var(--t-muted);">ou glisser-déposer des images ici</div>
                        </div>
                        <input type="file" id="inputPhotos" name="photos[]" multiple accept="image/jpeg,image/png,image/webp"
                               style="display:none;" onchange="previewPhotos(this)">
                        <div id="photoPreview" style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;"></div>
                    </div>
                </div>
            </div>

            <!-- Factures -->
            <div class="col-md-6">
                <div class="pac-card h-100" style="gap:0;">
                    <div class="pac-card-header">
                        <h5 class="pac-card-title"><i class="bi bi-receipt-cutoff"></i> Factures</h5>
                        <span class="badge-pill bp-indigo"><span class="dot"></span>Optionnel</span>
                    </div>
                    <div class="pac-card-body">
                        <p style="font-size:0.8125rem;color:var(--t-muted);margin-bottom:14px;">
                            Joignez les factures reçues lors de la réalisation (PDF, JPG, PNG — max 8 Mo chacune).
                        </p>
                        <div id="factureZone" class="drop-zone" onclick="document.getElementById('inputFactures').click()">
                            <i class="bi bi-file-earmark-text" style="font-size:2rem;color:var(--t-muted);opacity:.5;"></i>
                            <div style="font-size:0.875rem;font-weight:600;color:var(--t-secondary);margin-top:8px;">Cliquer pour sélectionner</div>
                            <div style="font-size:0.75rem;color:var(--t-muted);">ou glisser-déposer des fichiers ici</div>
                        </div>
                        <input type="file" id="inputFactures" name="factures[]" multiple accept="application/pdf,image/jpeg,image/png"
                               style="display:none;" onchange="previewFactures(this)">
                        <div id="facturePreview" style="display:flex;flex-direction:column;gap:6px;margin-top:12px;"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Infos complémentaires -->
        <div class="form-section">
            <div class="form-section-header">
                <i class="bi bi-clipboard2-pulse-fill"></i> Informations complémentaires
            </div>
            <div class="row g-4">
                <div class="col-md-6">
                    <label class="form-label">Statut du projet</label>
                    <select name="statut" class="form-select" required>
                        <option value="en_attente" <?= ($projet['statut'] === 'en_attente') ? 'selected' : '' ?>>En attente</option>
                        <option value="en_cours"   <?= ($projet['statut'] === 'en_cours')   ? 'selected' : '' ?>>En cours</option>
                        <option value="termine"    <?= ($projet['statut'] === 'termine')    ? 'selected' : '' ?>>Terminé</option>
                        <option value="suspendu"   <?= ($projet['statut'] === 'suspendu')   ? 'selected' : '' ?>>Suspendu</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phase / Étape actuelle</label>
                    <select name="etape_actuelle" class="form-select" required>
                        <option value="phase_preparatoire">1. Phase Préparatoire / Atelier de validation</option>
                        <option value="phase_realisation">2. Phase de Réalisation</option>
                        <option value="phase_fin">3. Fin de projet / Phase pilote</option>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Date de fin réelle <span style="color:var(--t-muted);font-weight:400;">(si "Terminé")</span></label>
                    <input type="date" name="date_fin_reelle" class="form-control" value="<?= htmlspecialchars($projet['date_fin_reelle'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Description des travaux réalisés <span style="color:var(--red);">*</span></label>
                    <textarea name="description_evolution" class="form-control" rows="4"
                              placeholder="Détaillez les avancements constatés à cette étape..." required></textarea>
                </div>
                <div class="col-12">
                    <label class="form-label">Difficultés / Blocages <span style="color:var(--t-muted);font-weight:400;">(optionnel)</span></label>
                    <textarea name="difficultes_rencontrees" class="form-control" rows="2"
                              placeholder="Ex: Intempéries, retard de livraison..."></textarea>
                </div>
                <div class="col-12 d-flex justify-content-end">
                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-check-lg"></i> Enregistrer l'évolution
                    </button>
                </div>
            </div>
        </div>

    </form>
    <?php endif; ?>
    <?php endif; ?>

</main>

<style>
.drop-zone {
    border: 2px dashed var(--c-200);
    border-radius: var(--r-md);
    padding: 28px 16px;
    text-align: center;
    cursor: pointer;
    transition: border-color .18s, background .18s;
    background: var(--c-50);
}
.drop-zone:hover {
    border-color: var(--c-primary);
    background: var(--c-primary-bg);
}
.photo-thumb {
    width: 72px; height: 72px;
    object-fit: cover;
    border-radius: var(--r-sm);
    border: 2px solid var(--c-200);
}
.facture-chip {
    display: flex; align-items: center; gap: 8px;
    padding: 8px 12px;
    background: var(--c-50);
    border: 1px solid var(--c-200);
    border-radius: var(--r-sm);
    font-size: 0.8125rem;
    color: var(--t-secondary);
}
</style>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sidebar.js"></script>
<script>
function recalcPct() {
    const checkboxes = document.querySelectorAll('input[data-poids]');
    let totalPoids = 0, coche = 0;
    checkboxes.forEach(cb => {
        const p = parseFloat(cb.dataset.poids) || 0;
        totalPoids += p;
        if (cb.checked) coche += p;
        const label = cb.closest('label');
        if (label) {
            label.style.background = cb.checked ? 'var(--green-light)' : 'var(--bg-card)';
            label.style.borderColor = cb.checked ? 'var(--green-ring)' : 'var(--c-200)';
        }
    });
    const pct = totalPoids > 0 ? Math.round((coche / totalPoids) * 100) : 0;
    const display = document.getElementById('pctDisplay');
    const bar = document.getElementById('pctBar');
    if (display) {
        display.textContent = pct + '%';
        display.style.color = pct >= 100 ? 'var(--green)' : pct >= 50 ? 'var(--c-primary)' : 'var(--yellow)';
    }
    if (bar) {
        bar.style.width = pct + '%';
        bar.className = 'progress-bar ' + (pct >= 100 ? 'green' : pct >= 50 ? '' : 'yellow');
    }
}

function previewPhotos(input) {
    const container = document.getElementById('photoPreview');
    container.innerHTML = '';
    Array.from(input.files).forEach(file => {
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.createElement('img');
            img.src = e.target.result;
            img.className = 'photo-thumb';
            img.title = file.name;
            container.appendChild(img);
        };
        reader.readAsDataURL(file);
    });
    if (input.files.length > 0) {
        document.querySelector('#photoZone div').textContent = input.files.length + ' photo(s) sélectionnée(s)';
    }
}

function previewFactures(input) {
    const container = document.getElementById('facturePreview');
    container.innerHTML = '';
    Array.from(input.files).forEach(file => {
        const chip = document.createElement('div');
        chip.className = 'facture-chip';
        chip.innerHTML = `<i class="bi bi-file-earmark-text" style="color:var(--c-primary);font-size:1rem;flex-shrink:0;"></i>
                          <span style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;">${file.name}</span>
                          <span style="color:var(--t-muted);font-size:0.75rem;flex-shrink:0;">${(file.size/1024/1024).toFixed(1)} Mo</span>`;
        container.appendChild(chip);
    });
}

// Drag & drop photos
const photoZone = document.getElementById('photoZone');
if (photoZone) {
    photoZone.addEventListener('dragover', e => { e.preventDefault(); photoZone.style.borderColor = 'var(--c-primary)'; });
    photoZone.addEventListener('dragleave', () => { photoZone.style.borderColor = 'var(--c-200)'; });
    photoZone.addEventListener('drop', e => {
        e.preventDefault();
        photoZone.style.borderColor = 'var(--c-200)';
        const input = document.getElementById('inputPhotos');
        input.files = e.dataTransfer.files;
        previewPhotos(input);
    });
}

recalcPct();
</script>
<?php include '../includes/notif_bell.php'; ?>
</body>
</html>

