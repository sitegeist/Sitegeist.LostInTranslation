import React, { useEffect, useState } from 'react'

import { neos } from '@neos-project/neos-ui-decorators'
import { Button, Dialog, Icon } from '@neos-project/react-ui-components'

import { registerTranslationDialog } from './translationRequest'

const STUCK_AFTER_MS = 60000

const TranslatePasteDialog = ({ i18nRegistry }) => {
    const [request, setRequest] = useState(null)
    const [isTranslating, setIsTranslating] = useState(false)
    const [isStuck, setIsStuck] = useState(false)

    useEffect(() => registerTranslationDialog(setRequest), [])

    // A translation the editor did not start here runs until `finished` settles. If the request behind it fails, that
    // may never happen, so the editor can close the dialog after a while.
    useEffect(() => {
        if (!request?.isAdoption) {
            return undefined
        }
        setIsTranslating(true)
        setIsStuck(false)
        const stuckTimer = setTimeout(() => setIsStuck(true), STUCK_AFTER_MS)
        request.finished.finally(() => {
            clearTimeout(stuckTimer)
            setIsTranslating(false)
            setRequest(null)
        })
        return () => clearTimeout(stuckTimer)
    }, [request])

    if (request === null) {
        return null
    }

    const t = (id, fallback, params = {}) =>
        i18nRegistry.translate(id, fallback, params, 'Sitegeist.LostInTranslation', 'Main')
    const close = () => {
        setIsTranslating(false)
        setRequest(null)
    }
    const keep = () => {
        if (!isTranslating || isStuck) {
            close()
        }
    }
    const translate = () => {
        setIsTranslating(true)
        request.translate().finally(close)
    }
    const params = { source: request.sourceLabel, target: request.targetLabel }

    return (
        <Dialog
            id="sitegeist-lostintranslation-TranslatePasteDialog"
            isOpen
            title={
                <div>
                    <Icon icon="language" />
                    <span style={{ marginLeft: '8px' }}>
                        {request.isAdoption
                            ? t('pasteDialog.titleAdoption', 'Translating the copied page')
                            : t('pasteDialog.title', 'Translate the pasted content?')}
                    </span>
                </div>
            }
            onRequestClose={keep}
            actions={[
                request.isAdoption && isStuck && (
                    <Button key="close" style="lighter" hoverStyle="brand" onClick={close}>
                        {t('pasteDialog.close', 'Close')}
                    </Button>
                ),
                !request.isAdoption && (
                    <Button key="keep" style="lighter" hoverStyle="brand" disabled={isTranslating} onClick={keep}>
                        {t('pasteDialog.keep', 'Keep original')}
                    </Button>
                ),
                <Button
                    key="translate"
                    style="success"
                    hoverStyle="success"
                    disabled={isTranslating}
                    onClick={translate}
                >
                    {isTranslating ? (
                        <span>
                            <Icon icon="spinner" spin />
                            <span style={{ marginLeft: '8px' }}>{t('view.translating', 'Translating...')}</span>
                        </span>
                    ) : (
                        t('pasteDialog.translate', 'Translate')
                    )}
                </Button>,
            ].filter(Boolean)}
        >
            <div style={{ padding: '16px' }}>
                {request.isAdoption
                    ? t(
                          'pasteDialog.descriptionAdoption',
                          'The page is being copied to "{target}" and translated.',
                          params
                      )
                    : t(
                          'pasteDialog.description',
                          'The content was copied from "{source}" to "{target}". Should it be translated automatically?',
                          params
                      )}
            </div>
        </Dialog>
    )
}

export default neos((globalRegistry) => ({
    i18nRegistry: globalRegistry.get('i18n'),
}))(TranslatePasteDialog)
