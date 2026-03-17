// Main JavaScript File

document.addEventListener('DOMContentLoaded', function() {
    // Initialize tooltips or other JS functionality
    console.log('Student Attendance System loaded');
});

// Format date helper
function formatDate(date) {
    const options = { year: 'numeric', month: 'long', day: 'numeric' };
    return new Date(date).toLocaleDateString(undefined, options);
}

// Alert helper
function showAlert(message, type = 'success') {
    const alertDiv = document.createElement('div');
    alertDiv.className = `alert alert-${type}`;
    alertDiv.textContent = message;
    
    const container = document.querySelector('.content-section') || document.querySelector('.main-content');
    if (container) {
        container.insertBefore(alertDiv, container.firstChild);
        
        setTimeout(() => {
            alertDiv.remove();
        }, 5000);
    }
}

// AJAX helper
function makeRequest(url, method = 'GET', data = null) {
    const options = {
        method: method,
        headers: {
            'Content-Type': 'application/x-www-form-urlencoded'
        }
    };
    
    if (data && method !== 'GET') {
        options.body = new URLSearchParams(data).toString();
    }
    
    return fetch(url, options)
        .then(response => response.json())
        .catch(error => console.error('Error:', error));
}
