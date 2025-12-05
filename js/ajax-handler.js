// AJAX Handler for Sony Sugar Portal

// Base URL for AJAX endpoints
const API_BASE_URL = 'ajax_endpoints.php';

/**
 * Make an AJAX request to the server
 * @param {string} action - The action to perform
 * @param {Object} data - Data to send with the request
 * @param {string} method - HTTP method (GET, POST, etc.)
 * @returns {Promise} - Promise that resolves with the response data
 */
function makeAjaxRequest(action, data = {}, method = 'GET') {
    // Add CSRF token if available
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    if (csrfToken) {
        data.csrf_token = csrfToken;
    }

    // Add action to data
    data.action = action;

    const url = new URL(API_BASE_URL, window.location.origin);
    
    // For GET requests, add data to URL
    if (method.toUpperCase() === 'GET') {
        Object.keys(data).forEach(key => {
            url.searchParams.append(key, data[key]);
        });
    }

    return fetch(url, {
        method: method,
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded',
            'X-Requested-With': 'XMLHttpRequest'
        },
        credentials: 'same-origin',
        body: method.toUpperCase() !== 'GET' ? new URLSearchParams(data).toString() : null
    })
    .then(response => {
        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        return response.json();
    });
}

// Application Management
const ApplicationManager = {
    // Get application details
    getDetails: function(applicationId) {
        return makeAjaxRequest('get_application_details', { id: applicationId });
    },

    // Update application status
    updateStatus: function(applicationId, status) {
        return makeAjaxRequest('update_application_status', { 
            id: applicationId, 
            status: status 
        }, 'POST');
    },

    // Update application status with callback
    updateApplicationStatus: function(applicationId, action, callback) {
        this.updateStatus(applicationId, action)
            .then(response => {
                if (response.success) {
                    callback(true, response);
                    // Update stats after successful status update
                    DashboardManager.getStats()
                        .then(statsResponse => {
                            if (statsResponse.success) {
                                this.updateStatsUI(statsResponse.data);
                            }
                        });
                } else {
                    callback(false, response);
                }
            })
            .catch(error => {
                console.error('Error updating application status:', error);
                callback(false, { message: 'An error occurred while updating the status.' });
            });
    },

    // Update stats in the UI
    updateStatsUI: function(stats) {
        if (!stats) return;
        
        // Update stats counters
        const statsElements = {
            'total': document.querySelector('.stats-total'),
            'pending': document.querySelector('.stats-pending'),
            'approved': document.querySelector('.stats-approved'),
            'rejected': document.querySelector('.stats-rejected')
        };

        for (const [key, element] of Object.entries(statsElements)) {
            if (element && stats[key] !== undefined) {
                element.textContent = stats[key];
            }
        }
    },

    // Search applications
    search: function(query, status = '') {
        return makeAjaxRequest('search_applications', { 
            q: query, 
            status: status 
        });
    },

    // Delete application
    delete: function(applicationId) {
        return makeAjaxRequest('delete_application', { 
            id: applicationId 
        }, 'POST');
    }
};

// Dashboard Management
const DashboardManager = {
    // Get dashboard statistics
    getStats: function() {
        return makeAjaxRequest('get_dashboard_stats');
    },

    // Update dashboard settings
    updateSettings: function(settings) {
        return makeAjaxRequest('update_dashboard_settings', settings, 'POST');
    }
};

// User Interface Helpers
const UI = {
    // Show loading indicator
    showLoading: function(element) {
        const loadingHtml = `
            <div class="d-flex align-items-center">
                <div class="spinner-border spinner-border-sm me-2" role="status">
                    <span class="visually-hidden">Loading...</span>
                </div>
                <span>Processing...</span>
            </div>`;
        
        if (element) {
            element.innerHTML = '';
            element.insertAdjacentHTML('beforeend', loadingHtml);
        }
        return loadingHtml;
    },

    // Show success message
    showSuccess: function(message, element, autoHide = true) {
        const alertId = 'alert-' + Math.random().toString(36).substr(2, 9);
        const html = `
            <div id="${alertId}" class="alert alert-success alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="fas fa-check-circle me-2"></i>
                <div>${message}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>`;
        
        if (element) {
            element.innerHTML = '';
            element.insertAdjacentHTML('beforeend', html);
            
            if (autoHide) {
                // Auto-hide after 3 seconds
                setTimeout(() => {
                    const alert = document.getElementById(alertId);
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 3000);
            }
        }
        return html;
    },

    // Show error message
    showError: function(message, element, autoHide = true) {
        const alertId = 'alert-' + Math.random().toString(36).substr(2, 9);
        const html = `
            <div id="${alertId}" class="alert alert-danger alert-dismissible fade show d-flex align-items-center" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>
                <div>${message}</div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>`;
        
        if (element) {
            element.innerHTML = '';
            element.insertAdjacentHTML('beforeend', html);
            
            if (autoHide) {
                // Auto-hide after 5 seconds
                setTimeout(() => {
                    const alert = document.getElementById(alertId);
                    if (alert) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            }
        }
        return html;
    },

    // Update status badge
    updateStatusBadge: function(element, status) {
        if (!element) return;
        
        const statusClasses = {
            'pending': 'bg-warning text-dark',
            'approved': 'bg-success text-white',
            'rejected': 'bg-danger text-white',
            'in_progress': 'bg-info text-white',
            'completed': 'bg-primary text-white'
        };

        const statusText = status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
        const statusClass = statusClasses[status.toLowerCase()] || 'bg-secondary text-white';
        
        // Preserve any additional classes that might be on the element
        const baseClass = element.className.split(' ').filter(cls => !cls.startsWith('bg-') && !cls.startsWith('text-')).join(' ');
        
        // Update the element
        element.className = `${baseClass} ${statusClass}`.trim();
        element.textContent = statusText;
        
        // Add animation class for visual feedback
        element.classList.add('status-updated');
        setTimeout(() => {
            element.classList.remove('status-updated');
        }, 1000);
        
        return element;
    },
    
    // Update action buttons state
    updateActionButtons: function(container, status) {
        if (!container) return;
        
        const buttons = container.querySelectorAll('.status-update-btn');
        buttons.forEach(button => {
            const buttonStatus = button.getAttribute('name');
            
            // Disable all buttons first
            button.disabled = true;
            button.classList.remove('btn-success', 'btn-danger');
            
            // Re-enable and style based on current status
            if (buttonStatus === status) {
                button.classList.add(buttonStatus === 'approve' ? 'btn-success' : 'btn-danger');
            } else {
                button.disabled = false;
            }
        });
    }
};

// Initialize AJAX functionality when DOM is loaded
document.addEventListener('DOMContentLoaded', function() {
    // Add CSRF token to all forms
    const forms = document.querySelectorAll('form[method="post"]');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content;
    
    if (csrfToken) {
        forms.forEach(form => {
            if (!form.querySelector('input[name="csrf_token"]')) {
                const csrfInput = document.createElement('input');
                csrfInput.type = 'hidden';
                csrfInput.name = 'csrf_token';
                csrfInput.value = csrfToken;
                form.appendChild(csrfInput);
            }
        });
    }

    // Add AJAX functionality to all status update buttons
    document.querySelectorAll('.status-update-btn').forEach(button => {
        button.addEventListener('click', function(e) {
            e.preventDefault();
            
            const applicationId = this.dataset.applicationId;
            const newStatus = this.dataset.status;
            const statusBadge = document.querySelector(`#status-badge-${applicationId}`);
            const statusMessage = document.querySelector(`#status-message-${applicationId}`) || 
                                document.createElement('div');
            
            if (!statusMessage.id) {
                statusMessage.id = `status-message-${applicationId}`;
                this.parentNode.appendChild(statusMessage);
            }

            UI.showLoading(statusMessage);
            
            ApplicationManager.updateStatus(applicationId, newStatus)
                .then(response => {
                    if (response.success) {
                        UI.updateStatusBadge(statusBadge, newStatus);
                        UI.showSuccess('Status updated successfully', statusMessage);
                        
                        // Optional: Close any open dropdowns
                        const dropdown = this.closest('.dropdown');
                        if (dropdown) {
                            const dropdownInstance = bootstrap.Dropdown.getInstance(dropdown);
                            if (dropdownInstance) {
                                dropdownInstance.hide();
                            }
                        }
                    } else {
                        throw new Error(response.message || 'Failed to update status');
                    }
                })
                .catch(error => {
                    console.error('Error updating status:', error);
                    UI.showError(error.message || 'An error occurred while updating the status', statusMessage);
                });
        });
    });

    // Initialize search functionality if search form exists
    const searchForm = document.getElementById('search-form');
    if (searchForm) {
        searchForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const searchInput = this.querySelector('input[name="q"]');
            const statusFilter = this.querySelector('select[name="status"]');
            const resultsContainer = document.getElementById('search-results') || 
                                   document.createElement('div');
            
            if (!resultsContainer.id) {
                resultsContainer.id = 'search-results';
                this.after(resultsContainer);
            }

            UI.showLoading(resultsContainer);
            
            ApplicationManager.search(searchInput.value, statusFilter?.value || '')
                .then(response => {
                    if (response.success) {
                        // Clear previous results
                        resultsContainer.innerHTML = '';
                        
                        if (response.data.length > 0) {
                            // Create a table to display results
                            const table = document.createElement('table');
                            table.className = 'table table-striped table-hover';
                            
                            // Create table header
                            const thead = document.createElement('thead');
                            thead.innerHTML = `
                                <tr>
                                    <th>Name</th>
                                    <th>Email</th>
                                    <th>Institution</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>`;
                            
                            // Create table body
                            const tbody = document.createElement('tbody');
                            response.data.forEach(application => {
                                const row = document.createElement('tr');
                                row.innerHTML = `
                                    <td>${application.full_name || 'N/A'}</td>
                                    <td>${application.email || 'N/A'}</td>
                                    <td>${application.institution || 'N/A'}</td>
                                    <td>
                                        <span class="badge ${application.status === 'approved' ? 'bg-success' : 
                                            application.status === 'rejected' ? 'bg-danger' : 'bg-warning'}">
                                            ${application.status || 'N/A'}
                                        </span>
                                    </td>
                                    <td>
                                        <button class="btn btn-sm btn-primary view-application" 
                                                data-id="${application.id}">
                                            <i class="fas fa-eye"></i> View
                                        </button>
                                    </td>
                                `;
                                tbody.appendChild(row);
                            });
                            
                            table.appendChild(thead);
                            table.appendChild(tbody);
                            resultsContainer.appendChild(table);
                            
                            // Add event listeners to view buttons
                            resultsContainer.querySelectorAll('.view-application').forEach(button => {
                                button.addEventListener('click', function() {
                                    const applicationId = this.dataset.id;
                                    // Implement view functionality here
                                    console.log('View application:', applicationId);
                                });
                            });
                        } else {
                            resultsContainer.innerHTML = `
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    No applications found matching your search criteria.
                                </div>`;
                        }
                    } else {
                        throw new Error(response.message || 'Failed to search applications');
                    }
                })
                .catch(error => {
                    console.error('Search error:', error);
                    UI.showError(error.message || 'An error occurred while searching', resultsContainer);
                });
        });
    }
});

// Export modules for use in other scripts
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        makeAjaxRequest,
        ApplicationManager,
        DashboardManager,
        UI
    };
}
