// Initialisation de la courbe d'avancement pour le tableau de bord du Port
document.addEventListener("DOMContentLoaded", function () {
    const canvasElement = document.getElementById('curveAvancement');
    
    // On vérifie que le canvas existe bien sur la page avant de dessiner
    if (canvasElement) {
        const ctx = canvasElement.getContext('2d');
        new Chart(ctx, {
            type: 'line',
            data: {
                labels: ['Janv', 'Fév', 'Mars', 'Avril', 'Mai', 'Juin'], // Mois de suivi
                datasets: [
                    {
                        label: 'Délai Consommé (%)',
                        data: [15, 30, 45, 60, 75, 90], // Courbe théorique du temps
                        borderColor: '#cbd5e1',
                        borderWidth: 2,
                        borderDash: [5, 5],
                        fill: false,
                        tension: 0.1
                    },
                    {
                        label: 'Avancement Réel (%)',
                        data: [10, 25, 45, 55, 70, 85], // Courbe terrain
                        borderColor: '#1e3a8a', // Bleu Marine PAC
                        backgroundColor: 'rgba(30, 58, 138, 0.1)',
                        borderWidth: 3,
                        fill: true,
                        tension: 0.3
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'bottom',
                        labels: { font: { size: 11, weight: 'bold' } }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        max: 100,
                        ticks: { callback: function(value) { return value + '%'; } }
                    }
                }
            }
        });
    }
});