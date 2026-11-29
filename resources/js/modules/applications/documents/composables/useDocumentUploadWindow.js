import {
    inject,
    provide,
    shallowRef,
} from 'vue';

const DOCUMENT_UPLOAD_WINDOW_KEY = Symbol(
    'application-document-upload-window'
);

export function provideDocumentUploadWindow() {
    const uploadModalRef = shallowRef(null);

    const lastUploadedBatch = shallowRef(null);
    const lastProcessingFinished = shallowRef(null);

    function notifySourcesUploaded(payload) {
        lastUploadedBatch.value = {
            applicationId: Number(payload.applicationId),
            batchId: Number(payload.batchId),
        };
    }

    function notifyProcessingFinished(payload) {
        lastProcessingFinished.value = {
            applicationId: Number(payload.applicationId),
            batchId: Number(payload.batchId),
            status: payload.status,
            hasErrors: payload.hasErrors === true,
        };
    }

    const uploadWindow = {
        uploadModalRef,

        lastUploadedBatch,
        lastProcessingFinished,

        notifySourcesUploaded,
        notifyProcessingFinished,
    };

    provide(
        DOCUMENT_UPLOAD_WINDOW_KEY,
        uploadWindow
    );

    return uploadWindow;
}

export function useDocumentUploadWindow() {
    const uploadWindow = inject(
        DOCUMENT_UPLOAD_WINDOW_KEY,
        null
    );

    if (!uploadWindow) {
        throw new Error(
            'Загрузчик должен находиться внутри карточки '
            + 'с provideDocumentUploadWindow().'
        );
    }

    return uploadWindow;
}