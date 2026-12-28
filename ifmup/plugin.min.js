(function () {
    'use strict';

    function sanitizeMediaUrl(rawUrl) {
        var s = String(rawUrl || '').trim();
        if (!s) return '';
        if (/^(https?:\/\/|\/)/i.test(s)) return s;
        return '';
    }

    function getOption(editor, keys, defaultValue) {
        for (var i = 0; i < keys.length; i++) {
            var key = keys[i];
            var val;
            if (editor.options && typeof editor.options.get === 'function') {
                val = editor.options.get(key);
            } else if (typeof editor.getParam === 'function') {
                val = editor.getParam(key);
            }
            if (val !== undefined && val !== null && val !== '') {
                return val;
            }
        }
        return defaultValue;
    }

    function registerOptions(editor) {
        if (!editor.options || typeof editor.options.register !== 'function') {
            return;
        }
        var stringOptions = [
            'ifmup_access_token',
            'ibrowser_access_token',
            'ifmup_default_gallery',
            'ibrowser_default_gallery',
            'ifmup_lang',
            'ibrowser_context_identifier'
        ];
        for (var i = 0; i < stringOptions.length; i++) {
            var key = stringOptions[i];
            if (typeof editor.options.isRegistered === 'function' && editor.options.isRegistered(key)) {
                continue;
            }
            editor.options.register(key, {
                processor: 'string',
                default: ''
            });
        }
    }

    function createPlugin(pluginName) {
        return function (editor, pluginUrl) {
            registerOptions(editor);

            function IBrowserInternal() {
                this.editorInstance = editor;
                this.selectedElement = null;
                this.baseURL = pluginUrl + '/ibrowser.php';
            }

            IBrowserInternal.prototype.getImgParam = function (oImageElement, wArgs) {
                var dom = this.editorInstance.dom;
                var actualSrc = dom.getAttrib(oImageElement, 'data-mce-src') || dom.getAttrib(oImageElement, 'src');
                if (actualSrc) {
                    wArgs.src = actualSrc;
                }
                wArgs.alt = dom.getAttrib(oImageElement, 'alt');
                wArgs.title = dom.getAttrib(oImageElement, 'title');
                wArgs.width = dom.getStyle(oImageElement, 'width') || dom.getAttrib(oImageElement, 'width');
                wArgs.height = dom.getStyle(oImageElement, 'height') || dom.getAttrib(oImageElement, 'height');
                wArgs.border = dom.getAttrib(oImageElement, 'border');
                wArgs.align = dom.getAttrib(oImageElement, 'align');
                wArgs.className = dom.getAttrib(oImageElement, 'class');
                return wArgs;
            };

            IBrowserInternal.prototype.setCaption = function (baseElement, shouldHaveCaption, captionText, captionWrapperClass) {
                var dom = this.editorInstance.dom;
                var editorDoc = this.editorInstance.getDoc();
                var captionTextClass = 'caption';
                var currentWrapper = null;
                if (baseElement.parentNode && dom.hasClass(baseElement.parentNode, captionWrapperClass) && baseElement.parentNode.nodeName === 'SPAN') {
                    currentWrapper = baseElement.parentNode;
                }
                var existingCaptionTextSpan = null;
                if (currentWrapper && currentWrapper.lastChild && dom.hasClass(currentWrapper.lastChild, captionTextClass) && currentWrapper.lastChild.nodeName === 'SPAN') {
                    existingCaptionTextSpan = currentWrapper.lastChild;
                } else if (!currentWrapper && baseElement.nextSibling && dom.hasClass(baseElement.nextSibling, captionTextClass) && baseElement.nextSibling.nodeName === 'SPAN') {
                    existingCaptionTextSpan = baseElement.nextSibling;
                }
                if (shouldHaveCaption) {
                    if (existingCaptionTextSpan) {
                        dom.setAttrib(currentWrapper || existingCaptionTextSpan.parentNode, 'class', captionWrapperClass);
                        existingCaptionTextSpan.innerHTML = '';
                        existingCaptionTextSpan.appendChild(editorDoc.createTextNode(captionText || ''));
                    } else {
                        var newWrapper = dom.create('span', { 'class': captionWrapperClass });
                        var newCaptionTextSpan = dom.create('span', { 'class': captionTextClass });
                        newCaptionTextSpan.appendChild(editorDoc.createTextNode(captionText || ''));
                        dom.replace(newWrapper, baseElement, false);
                        newWrapper.appendChild(baseElement);
                        newWrapper.appendChild(newCaptionTextSpan);
                    }
                } else if (existingCaptionTextSpan) {
                    if (currentWrapper) {
                        currentWrapper.parentNode.insertBefore(baseElement, currentWrapper);
                        dom.remove(currentWrapper);
                    } else {
                        dom.remove(existingCaptionTextSpan);
                    }
                }
            };

            function processIBrowserData(ibInstance, rArgs) {
                var ed = ibInstance.editorInstance;
                var dom = ed.dom;
                var sel = ed.selection;
                var originalSelectedElm = ibInstance.selectedElement;
                var imgElmToUpdate = null;
                var linkElmToUpdate = null;

                if (originalSelectedElm) {
                    if (originalSelectedElm.nodeName === 'IMG') imgElmToUpdate = originalSelectedElm;
                    if (originalSelectedElm.nodeName === 'A') linkElmToUpdate = originalSelectedElm;
                    if (imgElmToUpdate && imgElmToUpdate.parentNode && imgElmToUpdate.parentNode.nodeName === 'A') {
                        linkElmToUpdate = imgElmToUpdate.parentNode;
                    } else if (linkElmToUpdate && linkElmToUpdate.firstChild && linkElmToUpdate.firstChild.nodeName === 'IMG') {
                        imgElmToUpdate = linkElmToUpdate.firstChild;
                    }
                }

                var safeSrc = sanitizeMediaUrl(rArgs.src);
                if (!rArgs.action || rArgs.action === '' || rArgs.action == 0) {
                    if (!imgElmToUpdate && safeSrc) {
                        var imgHTML = dom.createHTML('img', { src: safeSrc, alt: rArgs.alt || '', title: rArgs.title || '' });
                        ed.insertContent(imgHTML);
                        var allImgs = ed.getBody().getElementsByTagName('img');
                        imgElmToUpdate = Array.prototype.slice.call(allImgs).find(function (img) {
                            return dom.getAttrib(img, 'src') === safeSrc && !dom.getAttrib(img, 'data-mce-bogus');
                        });
                        if (imgElmToUpdate) sel.select(imgElmToUpdate);
                    }

                    if (imgElmToUpdate) {
                        dom.setAttribs(imgElmToUpdate, {
                            src: safeSrc || dom.getAttrib(imgElmToUpdate, 'src'),
                            alt: rArgs.alt || '',
                            title: rArgs.title || '',
                            border: rArgs.border || ''
                        });
                        var styles = {};
                        if (rArgs.hspace) styles['margin-left'] = styles['margin-right'] = rArgs.hspace + 'px';
                        if (rArgs.vspace) styles['margin-top'] = styles['margin-bottom'] = rArgs.vspace + 'px';
                        if (rArgs.align === 'left' || rArgs.align === 'right') {
                            styles['float'] = rArgs.align;
                        } else if (rArgs.align) {
                            styles['vertical-align'] = rArgs.align;
                        } else {
                            styles['float'] = '';
                            styles['vertical-align'] = '';
                        }
                        dom.setStyles(imgElmToUpdate, styles);
                        dom.setAttrib(imgElmToUpdate, 'class', rArgs.className || null);

                        var captionTarget = linkElmToUpdate || imgElmToUpdate;
                        ibInstance.setCaption(captionTarget, rArgs.caption, dom.getAttrib(imgElmToUpdate, 'title') || rArgs.title, rArgs.captionClass);
                    }
                } else if (rArgs.action == 2) {
                    var targetToUnlink = linkElmToUpdate || ((imgElmToUpdate && imgElmToUpdate.parentNode && imgElmToUpdate.parentNode.nodeName === 'A') ? imgElmToUpdate.parentNode : null);
                    if (targetToUnlink) {
                        sel.select(targetToUnlink);
                        ed.execCommand('unlink');
                    }
                }
                ed.nodeChanged();
            }

            var browserInstance = new IBrowserInternal();

            function openDialogHandler() {
                var selectedNode = editor.selection.getNode();
                if (editor.dom.hasClass(selectedNode, 'mceItem') && editor.dom.hasClass(selectedNode, 'mceNonEditable')) {
                    return;
                }
                browserInstance.selectedElement = selectedNode;

                var wArgs = {};
                if (browserInstance.selectedElement && browserInstance.selectedElement.nodeName.toLowerCase() === 'img') {
                    browserInstance.getImgParam(browserInstance.selectedElement, wArgs);
                }

                var accessToken = getOption(editor, ['ifmup_access_token', 'ibrowser_access_token'], '');
                if (!accessToken) {
                    editor.notificationManager.open({
                        text: 'iFmup configuration error: missing access_token.',
                        type: 'error'
                    });
                    return;
                }

                var params = new URLSearchParams();
                Object.keys(wArgs).forEach(function (key) {
                    if (wArgs[key] !== undefined && wArgs[key] !== null && typeof wArgs[key] !== 'object') {
                        params.set(key, String(wArgs[key]));
                    }
                });
                params.set('access_token', String(accessToken));

                var defaultGallery = getOption(editor, ['ifmup_default_gallery', 'ibrowser_default_gallery'], '');
                if (defaultGallery) {
                    params.set('default_gallery', String(defaultGallery));
                }

                var lang = getOption(editor, ['ifmup_lang', 'language'], '');
                if (lang) {
                    params.set('lang', String(lang).slice(0, 2).toLowerCase());
                }

                if (window.location.origin && window.location.origin !== 'null') {
                    params.set('editorOrigin', window.location.origin);
                }

                var dialogUrl = browserInstance.baseURL + '?' + params.toString();

                editor.windowManager.openUrl({
                    title: 'iFmup — Dim Works',
                    url: dialogUrl,
                    width: 1200,
                    height: 650,
                    buttons: [],
                    onMessage: function (dialogApi, messageData) {
                        if (!messageData || typeof messageData !== 'object') {
                            return;
                        }
                        if (messageData.mceAction === 'ibrowserReturnData' && messageData.data) {
                            try {
                                processIBrowserData(browserInstance, messageData.data);
                            } finally {
                                if (dialogApi && typeof dialogApi.close === 'function') {
                                    dialogApi.close();
                                }
                            }
                        } else if (messageData.mceAction === 'insertContent' && typeof messageData.content === 'string') {
                            editor.insertContent(messageData.content);
                        } else if (messageData.mceAction === 'closeIBrowserDialog' || messageData.mceAction === 'close') {
                            if (dialogApi && typeof dialogApi.close === 'function') {
                                dialogApi.close();
                            }
                        }
                    }
                });
            }

            if (pluginName === 'ibrowser') {
                editor.addCommand('mceIBrowser', openDialogHandler);
            } else {
                editor.addCommand('mceIFmup', openDialogHandler);
            }

            editor.ui.registry.addToggleButton(pluginName, {
                tooltip: pluginName === 'ifmup' ? 'iFmup File Manager' : 'iBrowser / iFmup',
                icon: 'image',
                onAction: openDialogHandler,
                onSetup: function (buttonApi) {
                    var nodeChangeHandler = function () {
                        var node = editor.selection.getNode();
                        var isActive = node.nodeName === 'IMG' || (node.nodeName === 'A' && node.firstChild && node.firstChild.nodeName === 'IMG');
                        if (editor.dom.hasClass(node, 'mceItem') && editor.dom.hasClass(node, 'mceNonEditable')) {
                            isActive = false;
                        }
                        if (buttonApi && typeof buttonApi.setActive === 'function') {
                            buttonApi.setActive(isActive);
                        }
                        if (buttonApi && typeof buttonApi.setEnabled === 'function') {
                            buttonApi.setEnabled(editor.selection.isEditable());
                        }
                    };
                    editor.on('NodeChange SelectionChange', nodeChangeHandler);
                    return function () {
                        editor.off('NodeChange SelectionChange', nodeChangeHandler);
                    };
                }
            });

            return {
                getInfo: function () {
                    return {
                        longname: 'iFmup File Manager & Media Browser (TinyMCE 7+)',
                        author: 'Dim Works',
                        authorurl: 'https://www.dimworks.org',
                        infourl: 'https://github.com/leuyim/iFmup',
                        version: '4.0.3'
                    };
                }
            };
        };
    }

    // Register both plugin names for seamless Standalone ('ifmup') and legacy/DWK ('ibrowser') usage
    tinymce.PluginManager.add('ifmup', createPlugin('ifmup'));
    tinymce.PluginManager.add('ibrowser', createPlugin('ibrowser'));
})();
