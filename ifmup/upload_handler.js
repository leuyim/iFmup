(function () {
    'use strict';

    const UPLOAD_URL = 'upload.php';
    const CHUNK_SIZE = Number(window.IFMUP_CHUNK_SIZE || (5 * 1024 * 1024));
    const localStorageKeyPrefix = 'ifmup_upload_';
    const I18N = window.IFMUP_I18N || {};

    function t(key, params) {
        let s = (I18N && I18N[key]) ? String(I18N[key]) : key;
        if (params) {
            Object.keys(params).forEach(function (k) {
                s = s.replace('{' + k + '}', String(params[k]));
            });
        }
        return s;
    }

    function randomHex(bytes) {
        if (window.crypto && typeof window.crypto.getRandomValues === 'function') {
            const arr = new Uint8Array(bytes);
            window.crypto.getRandomValues(arr);
            return Array.from(arr, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
        }
        return Math.random().toString(16).slice(2) + Math.random().toString(16).slice(2);
    }

    class UploadHandler {
        constructor(formElement, accessToken) {
            this.form = formElement;
            this.accessToken = accessToken;
            this.files = [];
            this.isUploading = false;
            this.uploadTarget = {};
            this.progressBar = document.getElementById('overallProgressBar');
            this.progressStatus = document.getElementById('uploadProgressStatus');
            this.progressList = document.getElementById('fileUploadList');
            this.submitButton = document.getElementById('submitButton');
            this.uploadingDiv = document.getElementById('uploading');
            this.fileInput = document.getElementById('archivos_upload');
            this.dropZone = document.getElementById('ifmupDropZone');
            this.originalButtonText = this.submitButton ? this.submitButton.innerHTML : '';
            this.totalBytesUploaded = 0;
            this.totalBytesToUpload = 0;
        }

        initialize() {
            this.form.addEventListener('submit', (e) => this.handleSubmit(e));
            this.cleanupStorage();
            this.bindDropZone();
            this.loadUploadTarget();
            this.loadFiles();
        }

        bindDropZone() {
            if (!this.dropZone || !this.fileInput) return;

            this.fileInput.addEventListener('change', () => {
                this.renderSelectedFilePreview();
            });

            this.dropZone.addEventListener('dragover', (e) => {
                e.preventDefault();
                this.dropZone.classList.add('is-dragover');
            });

            ['dragleave', 'dragend'].forEach((evtName) => {
                this.dropZone.addEventListener(evtName, () => {
                    this.dropZone.classList.remove('is-dragover');
                });
            });

            this.dropZone.addEventListener('drop', (e) => {
                e.preventDefault();
                this.dropZone.classList.remove('is-dragover');
                if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
                    try {
                        const dt = new DataTransfer();
                        Array.from(e.dataTransfer.files).forEach(function (f) { dt.items.add(f); });
                        this.fileInput.files = dt.files;
                    } catch (err) {
                        this._droppedFilesFallback = Array.from(e.dataTransfer.files);
                    }
                    this.renderSelectedFilePreview();
                }
            });
        }

        renderSelectedFilePreview() {
            const list = this.getInputFiles();
            const titleEl = this.dropZone ? this.dropZone.querySelector('.ifmup-dropzone-title') : null;
            if (!titleEl) return;
            if (list.length > 0) {
                titleEl.textContent = list.length + ' ' + list.map(function (f) { return f.name; }).join(', ').slice(0, 80);
            } else {
                titleEl.textContent = t('upload_dropzone_title');
            }
        }

        getInputFiles() {
            if (this.fileInput && this.fileInput.files && this.fileInput.files.length > 0) {
                return Array.from(this.fileInput.files);
            }
            return this._droppedFilesFallback || [];
        }

        loadFiles() {
            const selected = this.getInputFiles();
            this.files = [];
            if (selected.length > 0) {
                this.files = selected.map((file) => {
                    const uniqueId = this.generateUniqueId(file.name, file.size);
                    return {
                        file: file,
                        uniqueId: uniqueId,
                        name: file.name,
                        size: file.size,
                        status: 'pending',
                        chunks: this.createChunks(file, uniqueId),
                        resumeIndex: 0,
                        progress: 0,
                        element: null,
                        finalResponse: null
                    };
                });
                this.files.forEach((f) => {
                    f.resumeIndex = this.getResumeIndex(f.uniqueId, f.size);
                });
            }
        }

        loadUploadTarget() {
            const hiddenSubfolderPathInput = document.getElementById('user_subfolder_path_hidden');
            let selectedRadio = this.form.querySelector('input[name="destination_gallery_type"]:checked');
            if (!selectedRadio) {
                selectedRadio = this.form.querySelector('input[name="destination_gallery_type"]');
                if (selectedRadio) selectedRadio.checked = true;
            }
            this.uploadTarget = {
                destination_gallery_type: selectedRadio ? selectedRadio.value : 'user_root',
                user_subfolder_path: (selectedRadio && selectedRadio.dataset.subfolderPath) || (hiddenSubfolderPathInput ? hiddenSubfolderPathInput.value : '') || '',
                resize_max_dimension: (document.getElementById('resize_max_dimension') || {}).value || '=',
                context: (document.getElementById('context_field') || {}).value || ''
            };
        }

        generateUniqueId(filename, size) {
            return 'ifmup_' + Date.now().toString(36) + '_' + randomHex(8) + '_' + String(size || 0);
        }

        createChunks(file, uniqueId) {
            const chunks = [];
            let start = 0;
            let index = 0;
            while (start < file.size) {
                const end = Math.min(start + CHUNK_SIZE, file.size);
                chunks.push({
                    index: index,
                    start: start,
                    end: end,
                    blob: file.slice(start, end),
                    status: 'pending',
                    localStorageKey: `${localStorageKeyPrefix}${uniqueId}_${index}`
                });
                start = end;
                index++;
            }
            return chunks;
        }

        getResumeIndex(uniqueId, fileSize) {
            const key = `${localStorageKeyPrefix}${uniqueId}_resume_index`;
            try {
                const index = parseInt(localStorage.getItem(key) || '0', 10);
                const maxIndex = Math.ceil((fileSize || 0) / CHUNK_SIZE);
                return Math.min(isNaN(index) ? 0 : index, maxIndex);
            } catch (e) {
                return 0;
            }
        }

        saveResumeIndex(uniqueId, index) {
            const key = `${localStorageKeyPrefix}${uniqueId}_resume_index`;
            try {
                localStorage.setItem(key, String(index));
            } catch (e) {
                this.cleanupStorage();
            }
        }

        clearResumeInfo(uniqueId) {
            try {
                localStorage.removeItem(`${localStorageKeyPrefix}${uniqueId}_resume_index`);
                for (let i = 0; i < localStorage.length; i++) {
                    const key = localStorage.key(i);
                    if (key && key.startsWith(`${localStorageKeyPrefix}${uniqueId}_`)) {
                        localStorage.removeItem(key);
                        i--;
                    }
                }
            } catch (e) {}
        }

        cleanupStorage() {
            try {
                const now = Date.now();
                const threshold = 24 * 60 * 60 * 1000;
                for (let i = localStorage.length - 1; i >= 0; i--) {
                    const key = localStorage.key(i);
                    if (key && key.startsWith(localStorageKeyPrefix) && key.endsWith('_timestamp')) {
                        const ts = parseInt(localStorage.getItem(key) || '0', 10);
                        if (now - ts > threshold) {
                            const uid = key.replace(localStorageKeyPrefix, '').replace('_timestamp', '');
                            this.clearResumeInfo(uid);
                        }
                    }
                }
            } catch (e) {}
        }

        handleSubmit(e) {
            e.preventDefault();
            if (this.isUploading) return;

            this.loadFiles();
            this.loadUploadTarget();

            if (this.files.length === 0) {
                alert(t('alert_select_file'));
                return;
            }

            this.isUploading = true;
            this.submitButton.disabled = true;
            this.submitButton.innerHTML = `<i class="fas fa-spinner fa-spin"></i> ${t('upload_btn_sending')}`;
            this.uploadingDiv.style.display = 'block';
            this.progressStatus.textContent = t('upload_progress_starting');
            this.progressList.innerHTML = '';

            this.totalBytesUploaded = 0;
            this.totalBytesToUpload = this.files.reduce((sum, f) => sum + f.size, 0);

            this.files.forEach((file) => {
                const li = document.createElement('li');
                const statusSpan = document.createElement('span');
                statusSpan.className = 'file-status';
                statusSpan.textContent = t('upload_pending');
                li.appendChild(document.createTextNode(file.name + ' (' + this.formatBytes(file.size) + ') '));
                li.appendChild(statusSpan);
                file.element = li;
                this.progressList.appendChild(li);
            });

            this.updateOverallProgress();
            this.processQueue();
        }

        processQueue() {
            const pendingFiles = this.files.filter((f) => f.status === 'pending' || f.status === 'uploading');
            if (pendingFiles.length === 0) {
                this.checkQueueCompletion();
                return;
            }

            const file = pendingFiles[0];
            file.status = 'uploading';
            this.uploadFileChunks(file);
        }

        updateOverallProgress() {
            const percentage = this.totalBytesToUpload > 0
                ? Math.min(100, Math.round((this.totalBytesUploaded / this.totalBytesToUpload) * 100))
                : 0;
            if (this.progressBar) {
                this.progressBar.style.width = percentage + '%';
                this.progressBar.textContent = percentage + '%';
            }
        }

        uploadFileChunks(file) {
            const maxRetries = 3;
            let retryCount = 0;

            const uploadNextChunk = () => {
                if (file.resumeIndex >= file.chunks.length) {
                    file.status = 'completed';
                    file.element.querySelector('.file-status').textContent = t('upload_completed');
                    file.element.querySelector('.file-status').style.color = 'green';
                    this.clearResumeInfo(file.uniqueId);
                    this.processQueue();
                    return;
                }

                const chunk = file.chunks[file.resumeIndex];
                const chunkPercentage = Math.round(((file.resumeIndex + 1) / file.chunks.length) * 100);
                file.element.querySelector('.file-status').textContent = `${chunkPercentage}% (${file.resumeIndex + 1}/${file.chunks.length})`;

                this.uploadChunk(file, chunk)
                    .then((response) => {
                        if (response && response.status === 'success') {
                            retryCount = 0;
                            if (file.resumeIndex === file.chunks.length - 1) {
                                file.finalResponse = response;
                            }
                            this.totalBytesUploaded += chunk.blob.size;
                            file.resumeIndex++;
                            this.saveResumeIndex(file.uniqueId, file.resumeIndex);
                            this.updateOverallProgress();
                            uploadNextChunk();
                        } else {
                            handleChunkError((response && response.message) ? response.message : 'Unknown error');
                        }
                    })
                    .catch((error) => {
                        handleChunkError(error.message || 'Network error');
                    });
            };

            const handleChunkError = (message) => {
                retryCount++;
                if (retryCount <= maxRetries) {
                    file.element.querySelector('.file-status').textContent = t('upload_chunk_retrying', {
                        chunk: file.resumeIndex + 1,
                        total: file.chunks.length,
                        msg: message
                    });
                    file.element.querySelector('.file-status').style.color = 'orange';
                    setTimeout(uploadNextChunk, 2000 * retryCount);
                } else {
                    file.status = 'error';
                    file.element.querySelector('.file-status').textContent = t('upload_error_prefix') + message;
                    file.element.querySelector('.file-status').style.color = 'red';
                    this.isUploading = false;
                    this.submitButton.disabled = false;
                    this.submitButton.innerHTML = this.originalButtonText;
                }
            };

            uploadNextChunk();
        }

        uploadChunk(file, chunk) {
            return new Promise((resolve, reject) => {
                const formData = new FormData();
                formData.append('dzuuid', file.uniqueId);
                formData.append('dzchunkindex', String(chunk.index));
                formData.append('dztotalchunkcount', String(file.chunks.length));
                formData.append('dztotalfilesize', String(file.size));
                formData.append('dzyx_filename', file.name);
                formData.append('file', chunk.blob, file.name);
                formData.append('action', 'upload_chunk');
                formData.append('access_token', this.accessToken);
                formData.append('csrf_token_field', (document.getElementById('csrf_token_field') || {}).value || '');
                formData.append('destination_gallery_type', this.uploadTarget.destination_gallery_type);
                formData.append('user_subfolder_path', this.uploadTarget.user_subfolder_path);
                formData.append('resize_max_dimension', this.uploadTarget.resize_max_dimension);
                formData.append('context', this.uploadTarget.context);
                formData.append('lang', window.IFMUP_LANG || 'en');

                const xhr = new XMLHttpRequest();
                xhr.open('POST', UPLOAD_URL, true);
                xhr.onload = () => {
                    if (xhr.status >= 200 && xhr.status < 300) {
                        try {
                            resolve(JSON.parse(xhr.responseText));
                        } catch (e) {
                            reject(new Error('Invalid JSON response'));
                        }
                    } else {
                        let msg = 'HTTP ' + xhr.status;
                        try {
                            const errObj = JSON.parse(xhr.responseText);
                            if (errObj && errObj.message) msg = errObj.message;
                        } catch (err) {}
                        reject(new Error(msg));
                    }
                };
                xhr.onerror = () => reject(new Error('Network error'));
                xhr.send(formData);
            });
        }

        checkQueueCompletion() {
            const allCompleted = this.files.every((f) => f.status === 'completed');
            if (!allCompleted) return;

            this.isUploading = false;
            this.submitButton.disabled = false;
            this.submitButton.innerHTML = this.originalButtonText;
            this.uploadingDiv.style.display = 'none';
            this.progressStatus.textContent = t('upload_progress_complete');

            let context = '';
            try {
                context = sessionStorage.getItem('ibrowser_target_context') || '';
            } catch (e) {}
            const isFeatured = (context === 'featured_image') || (this.uploadTarget.context === 'featured_image');

            if (isFeatured && this.files.length === 1) {
                const uploadedFile = this.files[0];
                const uploadedData = uploadedFile.finalResponse || {};
                const imageUrl = uploadedData.url;
                const imageName = uploadedData.filename || uploadedFile.name;
                const altText = imageName.split('.').slice(0, -1).join('.') || imageName;

                if (imageUrl && window.parent && window.parent.postMessage) {
                    window.parent.postMessage({
                        source: 'ibrowser',
                        context: 'featured_image',
                        payload: {
                            imageUrl: imageUrl,
                            imageName: imageName,
                            altText: altText
                        }
                    }, window.location.origin);

                    this.progressStatus.textContent = t('upload_progress_featured');
                    if (window.self !== window.top) {
                        setTimeout(() => {
                            try {
                                window.close();
                            } catch (e) {
                                this.progressStatus.textContent = t('upload_progress_sent_close');
                            }
                        }, 500);
                    }
                    return;
                }
            }

            setTimeout(() => {
                const galleryLink = document.getElementById('galleryNavLink');
                if (galleryLink && galleryLink.href) {
                    window.location.href = galleryLink.href;
                } else {
                    window.location.reload();
                }
            }, 900);
        }

        formatBytes(bytes) {
            if (bytes === 0) return '0 Bytes';
            const k = 1024;
            const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
            const i = Math.floor(Math.log(bytes) / Math.log(k));
            return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('ifmupUploadForm');
        const tokenInput = document.getElementById('access_token_field');
        if (form && tokenInput && tokenInput.value) {
            window.uploadHandler = new UploadHandler(form, tokenInput.value);
            window.uploadHandler.initialize();
        }
    });
})();
