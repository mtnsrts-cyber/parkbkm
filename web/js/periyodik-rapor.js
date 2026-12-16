(() => {
    const form = document.getElementById('rapor-upload');
    if (!form) return;

    const input = form.querySelector('input[type=file]');
    const number = form.elements.rapor_no;
    const renew = form.elements.rapor_yenile;
    const button = form.querySelector('button[type=submit]');
    const progress = form.querySelector('progress');
    const status = form.querySelector('[role=status]');
    const details = form.querySelector('details');
    const refresh = form.querySelector('a');
    const countLimit = Number(form.dataset.countLimit) || 1;
    const postLimit = Number(form.dataset.postLimit) || Infinity;
    const fileLimit = Number(form.dataset.fileLimit) || Infinity;
    let job;

    function prepare(files) {
        const batches = [];
        const errors = [];
        const seen = new Set();
        let batch = [];
        // Leave room for multipart headers, form fields and the CSRF token.
        let bytes = 4096;
        for (const file of files) {
            const size = file.size + 1024;
            const key = file.name.replace(/\.pdf$/i, '').trim();
            if (file.size > fileLimit || size + 4096 > postLimit) {
                errors.push(`${file.name}: Tek dosya için sunucu boyut sınırı aşıldı.`);
                continue;
            }
            if (seen.has(key)) {
                errors.push(`${file.name}: Aynı rapor numarası tekrar seçildi.`);
                continue;
            }
            seen.add(key);
            if (batch.length >= countLimit || bytes + size > postLimit) {
                batches.push(batch);
                batch = [];
                bytes = 4096;
            }
            batch.push(file);
            bytes += size;
        }
        if (batch.length) batches.push(batch);
        return {batches, errors, total: files.length, next: 0, uploaded: 0, renewed: 0};
    }

    function showErrors() {
        details.hidden = !job.errors.length;
        details.querySelector('div').textContent = job.errors.join('\n');
    }

    function report(message) {
        const done = job.uploaded + job.renewed + job.errors.length;
        progress.value = done;
        status.textContent = `${message} ${done}/${job.total} dosya işlendi. Yeni: ${job.uploaded}, yenilenen: ${job.renewed}, atlanan: ${job.errors.length}.`;
        showErrors();
    }

    input.addEventListener('change', () => {
        job = prepare(input.files);
        number.disabled = job.total > 1;
        renew.disabled = false;
        progress.hidden = refresh.hidden = true;
        button.textContent = 'PDF Yükle';
        button.disabled = !job.batches.length;
        status.textContent = `${job.total} dosya seçildi. ${job.batches.length} grup halinde yüklenecek.`;
        showErrors();
    });

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!job || button.disabled) return;
        button.disabled = input.disabled = number.disabled = renew.disabled = true;
        progress.hidden = false;
        progress.max = job.total;
        try {
            while (job.next < job.batches.length) {
                const batch = job.batches[job.next];
                report(`Grup ${job.next + 1}/${job.batches.length} yükleniyor. Sayfayı açık tutun.`);
                // Disabled controls are omitted, so only this batch and Yii's hidden fields are sent.
                const body = new FormData(form);
                if (job.total === 1) body.set('rapor_no', number.value);
                if (renew.checked) body.set('rapor_yenile', '1');
                body.set('batch_count', batch.length);
                for (const file of batch) body.append(input.name, file);
                const response = await fetch(form.action, {
                    method: 'POST', body, headers: {'X-Requested-With': 'XMLHttpRequest'}
                });
                if (!response.ok || response.redirected) {
                    throw new Error(`Sunucu yanıtı: ${response.status}. Oturumu ve bağlantıyı kontrol edin.`);
                }
                const result = await response.json();
                if (result.error) throw new Error(result.error);
                if (!Array.isArray(result.errors) || result.errors.length !== result.skipped ||
                    result.uploaded + result.renewed + result.skipped !== batch.length) {
                    throw new Error('Grubun tamamı doğrulanamadı.');
                }
                job.uploaded += result.uploaded;
                job.renewed += result.renewed;
                job.errors.push(...result.errors);
                job.next++;
            }
            report('Yükleme tamamlandı.');
            refresh.hidden = false;
            input.value = number.value = '';
            renew.checked = false;
            number.disabled = renew.disabled = false;
            button.textContent = 'PDF Yükle';
        } catch (error) {
            report(`Yükleme durdu. ${error.message}`);
            button.textContent = 'Kaldığı yerden devam et';
            button.disabled = false;
        } finally {
            input.disabled = false;
        }
    });
})();
