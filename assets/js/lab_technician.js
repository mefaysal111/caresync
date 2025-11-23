document.addEventListener('DOMContentLoaded', function() {
    console.log('Lab Technician module JavaScript loaded');

    // Form validation for login and profile
    const forms = document.querySelectorAll('.lab-technician-form form');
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

    // Lab report form validation
    const reportForm = document.querySelector('#report-form');
    if (reportForm) {
        reportForm.addEventListener('submit', function(e) {
            const patientId = document.querySelector('#patient_id').value;
            const reportName = document.querySelector('#report_name').value;
            const fileInput = document.querySelector('#report_file');
            if (!patientId || !reportName) {
                e.preventDefault();
                showAlert('danger', 'Please fill all required fields.', reportForm);
            } else if (fileInput.files.length > 0) {
                const file = fileInput.files[0];
                if (file.type !== 'application/pdf' || file.size > 5000000) {
                    e.preventDefault();
                    showAlert('danger', 'Please upload a PDF file up to 5MB.', reportForm);
                }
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