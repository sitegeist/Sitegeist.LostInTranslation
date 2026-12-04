let showDialog = null

export function registerTranslationDialog(show) {
    showDialog = show
    return () => {
        if (showDialog === show) {
            showDialog = null
        }
    }
}

/**
 * Asks the editor whether the copied content should be translated. When they agree, the dialog calls
 * `request.translate()` and stays open until the promise it returns settles, because translating a whole page takes
 * a while and nothing else in the UI shows that it is running.
 *
 * Without a mounted dialog there is nobody to ask, so the copy stays as it is.
 */
export function askForTranslation(request) {
    if (showDialog !== null) {
        showDialog({ ...request, isAdoption: false })
    }
}

/**
 * Shows that a translation the editor did not have to confirm is running, until `request.finished` settles.
 */
export function showTranslationProgress(request) {
    if (showDialog !== null) {
        showDialog({ ...request, isAdoption: true })
    }
}
