document.addEventListener('DOMContentLoaded', function() {
    console.log('Doctor module JavaScript loaded');

    // Form validation for login and profile
    const forms = document.querySelectorAll('.doctor-form form');
    forms.forEach(form => {
        form.addEventListener('submit', function(e) {
            const email = form.querySelector('input[type="email"]');
            if (email) {
                const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
                if (!emailRegex.test(email.value)) {
                    e.preventDefault();
                    showAlert('danger', 'Please enter a valid email address.', form);
                }
            }
        });
    });

    // Time slot form validation
    const timeSlotForm = document.querySelector('#time-slot-form');
    if (timeSlotForm) {
        timeSlotForm.addEventListener('submit', function(e) {
            const date = document.querySelector('#slot_date').value;
            const time = document.querySelector('#slot_time').value;
            const maxPatients = document.querySelector('#max_patients').value;
            if (!date || !time || maxPatients <= 0) {
                e.preventDefault();
                showAlert('danger', 'Please fill all fields with valid data.', timeSlotForm);
            }
        });
    }

    // Show alert dynamically
    function showAlert(type, message, parent) {
        const alert = document.createElement('div');
        alert.className = `alert alert-${type}`;
        alert.textContent = message;
        parent.prepend(alert);
        setTimeout(() => alert.remove(), 3000);
    }
});