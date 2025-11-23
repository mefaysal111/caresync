document.addEventListener('DOMContentLoaded', function() {
    console.log('Patient module JavaScript loaded');

    // Form validation for registration and profile
    const forms = document.querySelectorAll('.patient-form form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const email = form.querySelector('input[type="email"]');
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
            if (email && !emailRegex.test(email.value)) {
                e.preventDefault();
                showAlert('danger', 'Please enter a valid email address.', form);
            }
        });
    });

    // Show alert dynamically
    function showAlert(type, message, parent) {
        const alert = document.createElement('div');
        alert.className = `alert alert-${type}`;
        alert.textContent = message;
        parent.prepend(alert);
        setTimeout(() => alert.remove(), 3000);
    }

    // Enhance select elements
    const selects = document.querySelectorAll('select.form-control');
    selects.forEach(select => {
        select.addEventListener('change', function() {
            this.classList.add('selected');
        });
    });
});