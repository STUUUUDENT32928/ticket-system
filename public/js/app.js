/**
 * Système de Suivi de Tickets - JavaScript
 * Gestion des interactions et fonctionnalités dynamiques
 */

// ========================================
// Initialisation au chargement de la page
// ========================================

document.addEventListener('DOMContentLoaded', function() {
    console.log('✅ Ticket System initialized');
    
    // Initialiser toutes les fonctionnalités
    initializeTooltips();
    initializeNotifications();
    initializeFormValidation();
    initializeSearchFilters();
    initializeAutoRefresh();
    initializeConfirmations();
    initializeAIFeatures();
});

// ========================================
// Tooltips Bootstrap
// ========================================

function initializeTooltips() {
    const tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
    tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl);
    });
}

// ========================================
// Système de Notifications
// ========================================

function initializeNotifications() {
    // Charger les notifications toutes les 30 secondes
    if (document.getElementById('notification-badge')) {
        loadNotificationCount();
        setInterval(loadNotificationCount, 30000);
    }
}

function loadNotificationCount() {
    fetch('/notification/count')
        .then(response => response.json())
        .then(data => {
            const badge = document.getElementById('notification-badge');
            if (badge) {
                if (data.count > 0) {
                    badge.textContent = data.count;
                    badge.style.display = 'inline-block';
                } else {
                    badge.style.display = 'none';
                }
            }
        })
        .catch(error => console.error('Error loading notifications:', error));
}

// Marquer une notification comme lue (AJAX)
function markNotificationAsRead(notificationId) {
    fetch(`/notification/${notificationId}/read`, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            loadNotificationCount();
            // Retirer le style "non lu"
            const notifElement = document.querySelector(`[data-notification-id="${notificationId}"]`);
            if (notifElement) {
                notifElement.classList.remove('list-group-item-primary');
            }
        }
    })
    .catch(error => console.error('Error:', error));
}

// ========================================
// Validation des Formulaires
// ========================================

function initializeFormValidation() {
    const forms = document.querySelectorAll('.needs-validation');
    
    Array.from(forms).forEach(form => {
        form.addEventListener('submit', event => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }
            form.classList.add('was-validated');
        }, false);
    });
}

// ========================================
// Filtres de Recherche Dynamiques
// ========================================

function initializeSearchFilters() {
    const searchInput = document.querySelector('input[name="q"]');
    if (searchInput) {
        // Débounce pour éviter trop de requêtes
        let timeout;
        searchInput.addEventListener('input', function() {
            clearTimeout(timeout);
            timeout = setTimeout(() => {
                // Auto-submit après 500ms d'inactivité
                // this.form.submit();
            }, 500);
        });
    }
}

// ========================================
// Auto-Refresh (pour dashboard)
// ========================================

function initializeAutoRefresh() {
    // Rafraîchir le dashboard toutes les 5 minutes
    if (document.body.classList.contains('dashboard-page')) {
        setInterval(() => {
            location.reload();
        }, 300000); // 5 minutes
    }
}

// ========================================
// Confirmations de Suppression
// ========================================

function initializeConfirmations() {
    document.querySelectorAll('[data-confirm]').forEach(element => {
        element.addEventListener('click', function(e) {
            const message = this.getAttribute('data-confirm') || 'Êtes-vous sûr ?';
            if (!confirm(message)) {
                e.preventDefault();
            }
        });
    });
}

// ========================================
// Fonctionnalités IA
// ========================================

function initializeAIFeatures() {
    // Bouton de génération de réponse automatique
    const autoResponseBtn = document.getElementById('ai-auto-response-btn');
    if (autoResponseBtn) {
        autoResponseBtn.addEventListener('click', generateAutoResponse);
    }

    // Bouton de résumé des commentaires
    const summarizeBtn = document.getElementById('ai-summarize-btn');
    if (summarizeBtn) {
        summarizeBtn.addEventListener('click', summarizeComments);
    }
}

// Générer une réponse automatique avec l'IA
function generateAutoResponse() {
    const button = event.currentTarget;
    const ticketId = button.getAttribute('data-ticket-id');
    const textarea = document.querySelector('textarea[name*="[content]"]');
    
    if (!textarea) return;

    // Afficher un loader
    button.disabled = true;
    button.innerHTML = '<i class="bi bi-hourglass-split"></i> Génération...';

    fetch(`/ticket/${ticketId}/auto-response`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            textarea.value = data.response;
            showNotification('Réponse générée avec succès !', 'success');
        } else {
            showNotification('Erreur lors de la génération', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Erreur de connexion', 'error');
    })
    .finally(() => {
        button.disabled = false;
        button.innerHTML = '<i class="bi bi-robot"></i> Réponse auto (IA)';
    });
}

// Résumer les commentaires avec l'IA
function summarizeComments() {
    const button = event.currentTarget;
    const ticketId = button.getAttribute('data-ticket-id');
    const summaryDiv = document.getElementById('comments-summary');
    
    if (!summaryDiv) return;

    button.disabled = true;
    button.innerHTML = '<i class="bi bi-hourglass-split"></i> Résumé en cours...';

    fetch(`/ticket/${ticketId}/summarize-comments`, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            summaryDiv.innerHTML = `
                <strong><i class="bi bi-robot"></i> Résumé IA des commentaires :</strong><br>
                ${data.summary}
            `;
            summaryDiv.style.display = 'block';
            summaryDiv.classList.add('fade-in');
            showNotification('Résumé généré avec succès !', 'success');
        } else {
            showNotification('Erreur lors du résumé', 'error');
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Erreur de connexion', 'error');
    })
    .finally(() => {
        button.disabled = false;
        button.innerHTML = '<i class="bi bi-robot"></i> Résumer avec IA';
    });
}

// ========================================
// Notifications Toast
// ========================================

function showNotification(message, type = 'info') {
    const alertClass = type === 'success' ? 'alert-success' : 
                      type === 'error' ? 'alert-danger' : 
                      'alert-info';
    
    const notification = document.createElement('div');
    notification.className = `alert ${alertClass} alert-dismissible fade show position-fixed top-0 end-0 m-3`;
    notification.style.zIndex = '9999';
    notification.innerHTML = `
        ${message}
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    `;
    
    document.body.appendChild(notification);
    
    // Auto-supprimer après 5 secondes
    setTimeout(() => {
        notification.remove();
    }, 5000);
}

// ========================================
// Gestion des Statuts de Tickets (Drag & Drop)
// ========================================

function initializeDragAndDrop() {
    const draggables = document.querySelectorAll('.ticket-card[draggable="true"]');
    const dropZones = document.querySelectorAll('.status-column');

    draggables.forEach(draggable => {
        draggable.addEventListener('dragstart', handleDragStart);
        draggable.addEventListener('dragend', handleDragEnd);
    });

    dropZones.forEach(zone => {
        zone.addEventListener('dragover', handleDragOver);
        zone.addEventListener('drop', handleDrop);
        zone.addEventListener('dragleave', handleDragLeave);
    });
}

function handleDragStart(e) {
    this.classList.add('dragging');
    e.dataTransfer.effectAllowed = 'move';
    e.dataTransfer.setData('text/html', this.innerHTML);
    e.dataTransfer.setData('ticketId', this.dataset.ticketId);
}

function handleDragEnd(e) {
    this.classList.remove('dragging');
}

function handleDragOver(e) {
    if (e.preventDefault) {
        e.preventDefault();
    }
    e.dataTransfer.dropEffect = 'move';
    this.classList.add('drag-over');
    return false;
}

function handleDragLeave(e) {
    this.classList.remove('drag-over');
}

function handleDrop(e) {
    if (e.stopPropagation) {
        e.stopPropagation();
    }
    
    this.classList.remove('drag-over');
    
    const ticketId = e.dataTransfer.getData('ticketId');
    const newStatus = this.dataset.status;
    
    // Appel AJAX pour changer le statut
    updateTicketStatus(ticketId, newStatus);
    
    return false;
}

function updateTicketStatus(ticketId, newStatus) {
    fetch(`/ticket/${ticketId}/status/${newStatus}`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
        }
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            showNotification('Statut mis à jour avec succès', 'success');
            setTimeout(() => location.reload(), 1000);
        }
    })
    .catch(error => {
        console.error('Error:', error);
        showNotification('Erreur lors de la mise à jour', 'error');
    });
}

// ========================================
// Recherche en Temps Réel
// ========================================

function liveSearch(searchTerm, targetSelector) {
    const items = document.querySelectorAll(targetSelector);
    const term = searchTerm.toLowerCase();
    
    items.forEach(item => {
        const text = item.textContent.toLowerCase();
        if (text.includes(term)) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
}

// ========================================
// Export des Fonctions Globales
// ========================================

window.TicketSystem = {
    showNotification,
    generateAutoResponse,
    summarizeComments,
    markNotificationAsRead,
    liveSearch,
    updateTicketStatus
};

// ========================================
// Service Worker (optionnel pour PWA)
// ========================================

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        // navigator.serviceWorker.register('/sw.js')
        //     .then(reg => console.log('Service Worker registered'))
        //     .catch(err => console.log('Service Worker registration failed'));
    });
}

console.log('🚀 Ticket System JavaScript loaded successfully');