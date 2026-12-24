import './bootstrap';
import 'bootstrap';

const progressPanels = document.querySelectorAll('[data-progress-url], [data-list-progress-url], [data-verification-progress-url]');

if (progressPanels.length > 0) {
	let shouldRefresh = false;

	const updatePanel = async (panel) => {
		const response = await fetch(panel.dataset.progressUrl || panel.dataset.listProgressUrl || panel.dataset.verificationProgressUrl, {
			headers: { Accept: 'application/json' },
		});

		if (!response.ok) return;

		const progress = await response.json();
		const percent = progress.total > 0 ? Math.min(100, Math.round(progress.processed / progress.total * 100)) : 0;
		const statusText = progress.status.replaceAll('_', ' ');

		if (panel.matches('[data-verification-progress-url]')) {
			if (!progress.pending) shouldRefresh = true;
		} else if (panel.matches('[data-progress-url]')) {
			panel.querySelector('[data-progress-status]').textContent = statusText.charAt(0).toUpperCase() + statusText.slice(1);
			panel.querySelector('[data-progress-count]').textContent = `${progress.processed.toLocaleString()} / ${progress.total.toLocaleString()}`;
			const bar = panel.querySelector('[data-progress-bar]');
			bar.style.width = `${percent}%`;
			bar.setAttribute('aria-valuenow', String(percent));
		} else {
			panel.querySelector('[data-list-status]').textContent = statusText.charAt(0).toUpperCase() + statusText.slice(1);
			panel.querySelector('[data-list-count]').textContent = `${progress.processed.toLocaleString()} / ${progress.total.toLocaleString()}`;
			panel.querySelector('[data-list-percent]').textContent = `${percent}%`;
			panel.querySelector('[data-list-bar]').style.width = `${percent}%`;
			const stopForm = panel.querySelector('[data-list-stop]');
			if (stopForm) stopForm.hidden = progress.status === 'stopping';
		}

		shouldRefresh ||= ['completed', 'cancelled', 'failed'].includes(progress.status);
	};

	const updateProgress = async () => {
		if (document.hidden) return;

		await Promise.all([...progressPanels].map(updatePanel));
		if (shouldRefresh) window.location.reload();
	};

	updateProgress();
	document.addEventListener('visibilitychange', () => {
		if (!document.hidden) updateProgress();
	});
	window.setInterval(updateProgress, 5000);
}
