// AJAX functionality for interns.php

// Document ready handler
$(document).ready(function() {
    // Handle status update buttons (Approve/Reject)
    $(document).on('click', '.status-update-btn', function(e) {
        e.preventDefault();
        
        const button = $(this);
        const form = button.closest('form');
        const applicationId = form.find('input[name="application_id"]').val();
        const action = button.attr('name');
        const status = action === 'approve' ? 'approved' : 'rejected';
        const row = button.closest('tr');
        const statusBadge = row.find('.status-badge');
        const messageContainer = $('<div class="status-message"></div>');
        
        // Show loading state
        const originalText = button.html();
        button.html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Processing...');
        button.prop('disabled', true);
        
        // Make AJAX call
        $.ajax({
            url: 'ajax_endpoints.php',
            type: 'POST',
            data: {
                action: 'update_application_status',
                id: applicationId,
                status: status
            },
            dataType: 'json',
            success: function(response) {
                if (response.success) {
                    // Update status badge
                    updateStatusBadge(statusBadge, status);
                    
                    // Show success message
                    showSuccess('Status updated successfully', messageContainer);
                    
                    // Remove action buttons
                    form.closest('td').html(`
                        <span class="text-muted">No actions available</span>
                        <div class="status-message"></div>
                    `);
                    
                    // Add delete button
                    const deleteForm = `
                        <form method="POST" class="d-inline" onsubmit="return confirm('Are you sure you want to delete this application?');">
                            <input type="hidden" name="application_id" value="${applicationId}" />
                            <button type="submit" name="action" value="delete" class="btn btn-sm btn-outline-danger">Delete</button>
                        </form>
                    `;
                    $('.status-message').after(deleteForm);
                } else {
                    throw new Error(response.message || 'Failed to update status');
                }
            },
            error: function(xhr, status, error) {
                console.error('AJAX Error:', error);
                showError('An error occurred while updating the status', messageContainer);
                button.html(originalText);
                button.prop('disabled', false);
            }
        });
        
        // Add message container if it doesn't exist
        if (row.find('.status-message').length === 0) {
            form.after(messageContainer);
        }
    });
    
    // Function to update status badge
    function updateStatusBadge(element, status) {
        const statusClasses = {
            'pending': 'bg-warning text-dark',
            'approved': 'bg-success text-white',
            'rejected': 'bg-danger text-white',
            'in_progress': 'bg-info text-white',
            'completed': 'bg-primary text-white'
        };

        const statusText = status.charAt(0).toUpperCase() + status.slice(1).replace('_', ' ');
        const statusClass = statusClasses[status] || 'bg-secondary text-white';
        
        element.removeClass().addClass('badge status-badge ' + statusClass);
        element.text(statusText);
    }
    
    // Function to show success message
    function showSuccess(message, container) {
        container.html(`
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fas fa-check-circle me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `);
        
        // Auto-hide after 3 seconds
        setTimeout(() => {
            container.find('.alert').fadeOut(400, function() {
                $(this).remove();
            });
        }, 3000);
    }
    
    // Function to show error message
    function showError(message, container) {
        container.html(`
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i>${message}
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        `);
    }
});
