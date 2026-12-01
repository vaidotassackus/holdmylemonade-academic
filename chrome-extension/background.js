const OPEN_POPUP_MESSAGE_TYPE = 'HML_OPEN_POPUP'

chrome.runtime.onMessageExternal.addListener((message, _sender, sendResponse) => {
  if (message?.type !== OPEN_POPUP_MESSAGE_TYPE) {
    return
  }

  if (!chrome?.action?.openPopup) {
    sendResponse({
      ok: false,
      message: 'Popup opening is not supported in this Chrome version.'
    })
    return
  }

  chrome.action.openPopup()
    .then(() => {
      sendResponse({ ok: true })
    })
    .catch((error) => {
      sendResponse({
        ok: false,
        message: error?.message || 'Failed to open popup.'
      })
    })

  return true
})
