<?php
// Notification bell — inclure juste avant </body> dans chaque page
// Requiert : $pdo, $_SESSION['role'], $_SESSION['id']

$_nb_role   = strtolower($_SESSION['role'] ?? '');
$_nb_uid    = (int)($_SESSION['id'] ?? 0);
$_nb_list   = [];
$_nb_unread = 0;

try {
    if (in_array($_nb_role, ['admin', 'directeur'])) {
        // Admin et directeur voient TOUTES les actions des chefs
        $stmt = $pdo->query("SELECT n.id, n.titre, n.message, n.statut_lecture, n.date_creation,
                                    u.nom, u.prenom
                             FROM notifications n
                             JOIN utilisateurs u ON n.id_utilisateur = u.id
                             ORDER BY n.date_creation DESC LIMIT 30");
    } else {
        // Chef voit ses propres notifications
        $stmt = $pdo->prepare("SELECT n.id, n.titre, n.message, n.statut_lecture, n.date_creation,
                                      u.nom, u.prenom
                               FROM notifications n
                               JOIN utilisateurs u ON n.id_utilisateur = u.id
                               WHERE n.id_utilisateur = :id
                               ORDER BY n.date_creation DESC LIMIT 30");
        $stmt->execute(['id' => $_nb_uid]);
    }
    $_nb_list   = $stmt->fetchAll();
    $_nb_unread = count(array_filter($_nb_list, fn($n) => $n['statut_lecture'] === 'non_lu'));
} catch (Exception $e) { /* table pas encore créée ou absente */ }

if (!function_exists('_nb_timeago')) {
    function _nb_timeago(string $datetime): string {
        $diff = time() - strtotime($datetime);
        if ($diff < 60)      return "À l'instant";
        if ($diff < 3600)    return "Il y a " . floor($diff / 60) . " min";
        if ($diff < 86400)   return "Il y a " . floor($diff / 3600) . " h";
        if ($diff < 604800)  return "Il y a " . floor($diff / 86400) . " j";
        return date('d/m/Y', strtotime($datetime));
    }
}
?>

<div id="nb-wrap">
    <button id="nb-btn" onclick="nbToggle()" title="Notifications" aria-label="Notifications">
        <i class="bi bi-bell-fill"></i>
        <?php if ($_nb_unread > 0): ?>
        <span class="nb-badge"><?= $_nb_unread > 9 ? '9+' : $_nb_unread ?></span>
        <?php endif; ?>
    </button>

    <div id="nb-panel">
        <div class="nb-head">
            <span class="nb-head-title">
                <i class="bi bi-bell"></i> Notifications
                <?php if ($_nb_unread > 0): ?>
                <span class="nb-head-count"><?= $_nb_unread ?> non lue<?= $_nb_unread > 1 ? 's' : '' ?></span>
                <?php endif; ?>
            </span>
            <?php if ($_nb_unread > 0): ?>
            <button class="nb-mark-all" onclick="nbMarkAll()">Tout lire</button>
            <?php endif; ?>
        </div>

        <div class="nb-list" id="nb-list">
            <?php if (empty($_nb_list)): ?>
            <div class="nb-empty">
                <i class="bi bi-bell-slash"></i>
                <span>Aucune notification</span>
            </div>
            <?php else: ?>
                <?php foreach ($_nb_list as $n): ?>
                <div class="nb-item <?= $n['statut_lecture'] === 'non_lu' ? 'unread' : '' ?>">
                    <div class="nb-avatar"><?= strtoupper(substr($n['prenom'], 0, 1) . substr($n['nom'], 0, 1)) ?></div>
                    <div class="nb-body">
                        <div class="nb-who"><?= htmlspecialchars($n['prenom'] . ' ' . $n['nom']) ?></div>
                        <div class="nb-title"><?= htmlspecialchars($n['titre']) ?></div>
                        <div class="nb-msg"><?= htmlspecialchars($n['message']) ?></div>
                        <div class="nb-time"><i class="bi bi-clock" style="font-size:.65rem;"></i> <?= _nb_timeago($n['date_creation']) ?></div>
                    </div>
                    <?php if ($n['statut_lecture'] === 'non_lu'): ?>
                    <span class="nb-dot"></span>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
#nb-wrap {
    position: fixed;
    top: 18px;
    right: 24px;
    z-index: 950;
}
#nb-btn {
    position: relative;
    width: 40px; height: 40px;
    border-radius: 50%;
    border: 1.5px solid var(--c-150);
    background: var(--bg-card);
    box-shadow: 0 2px 8px rgba(0,0,0,.1);
    color: var(--t-secondary);
    font-size: 1rem;
    cursor: pointer;
    display: flex; align-items: center; justify-content: center;
    transition: background .15s, color .15s, box-shadow .15s;
}
#nb-btn:hover { background: var(--c-primary-bg); color: var(--c-primary); box-shadow: 0 4px 16px rgba(99,102,241,.15); }
.nb-badge {
    position: absolute;
    top: -5px; right: -5px;
    background: #ef4444;
    color: #fff;
    font-size: 0.58rem;
    font-weight: 800;
    border-radius: 99px;
    padding: 2px 5px;
    line-height: 1.4;
    border: 2px solid var(--bg-body);
    pointer-events: none;
    animation: nbPulse 2s infinite;
}
@keyframes nbPulse { 0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)} 50%{box-shadow:0 0 0 5px rgba(239,68,68,0)} }

#nb-panel {
    display: none;
    position: absolute;
    top: calc(100% + 10px);
    right: 0;
    width: 340px;
    background: var(--bg-card);
    border: 1px solid var(--c-150);
    border-radius: var(--r-lg);
    box-shadow: 0 12px 40px rgba(0,0,0,.16);
    overflow: hidden;
    transform-origin: top right;
}
#nb-panel.open {
    display: block;
    animation: nbSlide .18s ease;
}
@keyframes nbSlide { from { opacity:0; transform:scale(.96) translateY(-6px); } to { opacity:1; transform:scale(1) translateY(0); } }

.nb-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 14px 16px;
    border-bottom: 1px solid var(--c-150);
    background: var(--c-50);
}
.nb-head-title {
    display: flex;
    align-items: center;
    gap: 7px;
    font-weight: 700;
    font-size: 0.875rem;
    color: var(--t-primary);
}
.nb-head-count {
    font-size: 0.65rem;
    font-weight: 700;
    background: var(--c-primary);
    color: #fff;
    border-radius: 99px;
    padding: 2px 7px;
}
.nb-mark-all {
    font-size: 0.75rem;
    font-weight: 600;
    color: var(--c-primary);
    background: none;
    border: none;
    cursor: pointer;
    padding: 0;
    text-decoration: none;
}
.nb-mark-all:hover { text-decoration: underline; }

.nb-list { max-height: 420px; overflow-y: auto; }
.nb-list::-webkit-scrollbar { width: 4px; }
.nb-list::-webkit-scrollbar-track { background: transparent; }
.nb-list::-webkit-scrollbar-thumb { background: var(--c-200); border-radius: 4px; }

.nb-item {
    display: flex;
    align-items: flex-start;
    gap: 10px;
    padding: 12px 16px;
    border-bottom: 1px solid var(--c-100);
    transition: background .12s;
    position: relative;
    cursor: default;
}
.nb-item:last-child { border-bottom: none; }
.nb-item:hover { background: var(--c-50); }
.nb-item.unread { background: #eef2ff; }
.nb-item.unread:hover { background: #e8ecff; }

.nb-avatar {
    width: 34px; height: 34px;
    border-radius: 50%;
    background: linear-gradient(135deg, var(--c-primary), #818cf8);
    color: #fff;
    font-size: 0.68rem;
    font-weight: 800;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
    letter-spacing: .5px;
}
.nb-body { flex: 1; min-width: 0; }
.nb-who {
    font-size: 0.75rem;
    font-weight: 700;
    color: var(--c-primary);
    margin-bottom: 1px;
}
.nb-title {
    font-size: 0.8125rem;
    font-weight: 600;
    color: var(--t-primary);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}
.nb-msg {
    font-size: 0.75rem;
    color: var(--t-secondary);
    margin-top: 2px;
    line-height: 1.4;
    display: -webkit-box;
    -webkit-line-clamp: 2;
    -webkit-box-orient: vertical;
    overflow: hidden;
}
.nb-time {
    font-size: 0.68rem;
    color: var(--t-muted);
    margin-top: 5px;
}
.nb-dot {
    width: 8px; height: 8px;
    border-radius: 50%;
    background: var(--c-primary);
    flex-shrink: 0;
    margin-top: 5px;
}
.nb-empty {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 8px;
    padding: 40px 16px;
    color: var(--t-muted);
    font-size: 0.875rem;
}
.nb-empty i { font-size: 2.2rem; opacity: .25; }
</style>

<script>
(function () {
    function nbToggle() {
        document.getElementById('nb-panel').classList.toggle('open');
    }
    function nbMarkAll() {
        fetch('../api/marquer_lu.php', { method: 'POST' })
            .then(r => r.json())
            .then(() => {
                document.querySelectorAll('#nb-list .nb-item.unread').forEach(el => el.classList.remove('unread'));
                document.querySelectorAll('#nb-list .nb-dot').forEach(el => el.remove());
                const badge = document.querySelector('.nb-badge');
                if (badge) badge.remove();
                const btn = document.querySelector('.nb-mark-all');
                if (btn) btn.remove();
                const count = document.querySelector('.nb-head-count');
                if (count) count.remove();
            });
    }
    document.addEventListener('click', function (e) {
        const wrap = document.getElementById('nb-wrap');
        if (wrap && !wrap.contains(e.target)) {
            document.getElementById('nb-panel')?.classList.remove('open');
        }
    });
    window.nbToggle = nbToggle;
    window.nbMarkAll = nbMarkAll;
})();
</script>
