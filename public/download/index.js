const apiBaseUrl = '/api/';
// const apiBaseUrl = "http://localhost:8082/"

const alertPlaceholder = document.getElementById('liveAlertPlaceholder');

function downloadError(message) {
    const alert = document.createElement('div');
    alert.className = 'alert alert-danger';
    alert.setAttribute('role', 'alert');
    alert.textContent = 'Error downloading file: ' + message;
    alertPlaceholder.replaceChildren(alert);
}

async function downloadFile(station) {
    alertPlaceholder.innerHTML = '';

    const spinner = document.getElementById('downloadFileSpinner');
    spinner.classList.remove('d-none');
    const spinnerText = document.getElementById('downloadFileText');
    spinnerText.classList.remove('d-none');

    const checkbox = document.getElementById('acceptTermsYes');
    const emailInput = document.getElementById('email');
    const url = `${apiBaseUrl}download/`;

    const body = {
        file: station,
        agree: checkbox.checked ? 'yes' : 'no',
        email: emailInput.value
    };

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(body)
        });

        if (!response.ok) {
            const problem = await response.json().catch(() => null);
            downloadError(problem?.error || response.status);
            spinner.classList.add('d-none');
            spinnerText.classList.add('d-none');
            return;
        }

        const blob = await response.blob();

        // Only perform download if response is not empty
        if (blob.size === 0) {
            alertPlaceholder.innerHTML = `<div class="alert alert-warning" role="alert">No data returned for this station</div>`;
            spinner.classList.add('d-none');
            spinnerText.classList.add('d-none');
            return;
        }

        const downloadUrl = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = downloadUrl;
        a.download = `weather-data-${station}.zip`;
        document.body.appendChild(a);
        a.click();
        window.weatherAnalytics?.download(station);
        window.URL.revokeObjectURL(downloadUrl);
        a.remove();
    } catch (error) {
        downloadError(error.message);
    }

    spinner.classList.add('d-none');
    spinnerText.classList.add('d-none');
}

async function downloadHistory() {
    alertPlaceholder.innerHTML = '';

    const startInput = document.getElementById('startDate');
    const endInput = document.getElementById('endDate');
    if (!startInput.reportValidity() || !endInput.reportValidity()) return;
    const startDate = startInput.value;
    const endDate = endInput.value;
    if (startDate > endDate) {
        alertPlaceholder.innerHTML = '<div class="alert alert-danger" role="alert">Start date must be on or before end date.</div>';
        return;
    }

    const startTimestamp = new Date(startDate + 'T00:00:00+02:00').getTime();
    const endTimestamp = new Date(endDate + 'T23:59:59+02:00').getTime();

    if (endTimestamp - startTimestamp > 93 * 86400000) {
        downloadError('Choose a range of at most 93 days.');
        return;
    }

    const spinner = document.getElementById('downloadHistorySpinner');
    spinner.classList.remove('d-none');
    const spinnerText = document.getElementById('downloadHistoryText');
    spinnerText.classList.remove('d-none');

    const checkbox = document.getElementById('acceptTermsYes');
    const emailInput = document.getElementById('email');
    const url = `${apiBaseUrl}download/`;

    const body = {
        start: startTimestamp / 1000, // ms to s
        end: endTimestamp / 1000,
        agree: checkbox.checked ? 'yes' : 'no',
        email: emailInput.value
    };

    try {
        const response = await fetch(url, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(body)
        });

        if (!response.ok) {
            const problem = await response.json().catch(() => null);
            downloadError(problem?.error || response.status);
            spinner.classList.add('d-none');
            spinnerText.classList.add('d-none');
            return;
        }

        const blob = await response.blob();

        // Only perform download if response is not empty
        if (blob.size === 0) {
            alertPlaceholder.innerHTML = `<div class="alert alert-warning" role="alert">No data available for the selected date range.</div>`;
            spinner.classList.add('d-none');
            spinnerText.classList.add('d-none');
            return;
        }

        const downloadUrl = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = downloadUrl;
        a.download = `weather-data-sb-${startDate}-to-${endDate}.zip`;
        document.body.appendChild(a);
        a.click();
        window.weatherAnalytics?.download('sb', startDate, endDate);
        window.URL.revokeObjectURL(downloadUrl);
        a.remove();
    } catch (error) {
        downloadError(error.message);
    }

    spinner.classList.add('d-none');
    spinnerText.classList.add('d-none');
}

function enableButtons() {
    const checkbox = document.getElementById('acceptTermsYes');
    const emailInput = document.getElementById('email');
    const buttons = document.querySelectorAll('button[data-download]');

    const validEmail = emailInput.validity.valid;
    emailInput.classList.toggle('is-invalid', !!emailInput.value && !validEmail);
    const isValid = checkbox.checked && validEmail;

    buttons.forEach(button => {
        button.disabled = !isValid;
    });

}

function initializePage() {
    enableButtons();

    const inputElement = document.getElementById('email');
    inputElement.addEventListener('input', enableButtons);

    const checkboxElement = document.getElementById('acceptTermsYes');
    checkboxElement.addEventListener('change', enableButtons);

    // Set today based on South African Standard Time (UTC+2)
    const today = moment().utcOffset(2).format('YYYY-MM-DD');
    document.getElementById('endDate').setAttribute('max', today);
    document.getElementById('endDate').setAttribute('min', '2021-01-01');
    document.getElementById('startDate').setAttribute('max', today);
    document.getElementById('startDate').setAttribute('min', '2021-01-01');
}

document.addEventListener('DOMContentLoaded', initializePage);

