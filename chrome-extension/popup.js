const STORAGE_KEYS = {
  baseUrl: 'hml_ext_base_url',
  token: 'hml_ext_token',
  user: 'hml_ext_user',
  pendingConnectState: 'hml_ext_pending_connect_state',
  pendingConnectExpiresAt: 'hml_ext_pending_connect_expires_at'
}

const state = {
  baseUrl: 'https://holdmylemonade.com',
  token: '',
  user: null,
  kids: [],
  goals: [],
  currentStreak: 0,
  lemoBalance: 0,
  pendingConnectState: '',
  pendingConnectExpiresAt: ''
}

const AUTO_CONNECT_POLL_MS = 3000
let autoConnectPollInterval = null
let autoFinalizeInFlight = false

const els = {
  statusText: document.getElementById('statusText'),
  loginView: document.getElementById('loginView'),
  appView: document.getElementById('appView'),
  logoutBtn: document.getElementById('logoutBtn'),
  websiteConnectBtn: document.getElementById('websiteConnectBtn'),
  userLine: document.getElementById('userLine'),
  userMeta: document.getElementById('userMeta'),
  streakValue: document.getElementById('streakValue'),
  lemoValue: document.getElementById('lemoValue'),
  goalsListTitle: document.getElementById('goalsListTitle'),
  pendingCount: document.getElementById('pendingCount'),
  activeCount: document.getElementById('activeCount'),
  completedCount: document.getElementById('completedCount'),
  openPendingGoalsCard: document.getElementById('openPendingGoalsCard'),
  openActiveGoalsCard: document.getElementById('openActiveGoalsCard'),
  openCompletedGoalsCard: document.getElementById('openCompletedGoalsCard'),
  pendingList: document.getElementById('pendingList'),
  refreshBtn: document.getElementById('refreshBtn'),
  createGoalCard: document.getElementById('createGoalCard'),
  kidField: document.getElementById('kidField'),
  kidSelect: document.getElementById('kidSelect'),
  goalTitleInput: document.getElementById('goalTitleInput'),
  goalLemoInput: document.getElementById('goalLemoInput'),
  createGoalBtn: document.getElementById('createGoalBtn')
}

function storageGet(keys) {
  return new Promise((resolve) => {
    chrome.storage.local.get(keys, (items) => resolve(items || {}))
  })
}

function storageSet(data) {
  return new Promise((resolve) => {
    chrome.storage.local.set(data, () => resolve())
  })
}

function storageRemove(keys) {
  return new Promise((resolve) => {
    chrome.storage.local.remove(keys, () => resolve())
  })
}

function normalizeBaseUrl(value) {
  const raw = String(value || '').trim()
  if (!raw) return ''
  return raw.replace(/\/+$/, '')
}

function setStatus(message, type = '') {
  els.statusText.textContent = message || ''
  els.statusText.classList.remove('error', 'success')
  if (type) {
    els.statusText.classList.add(type)
  }
}

function describeError(error) {
  if (!error) return 'Unknown error'
  const endpoint = error?.endpoint ? ` (${error.endpoint})` : ''
  if (Number(error?.status || 0) === 0) return `Network error${endpoint}`
  if (error?.message) return `${error.message}${endpoint}`
  return `Request failed${endpoint}`
}

function isUnauthorizedError(error) {
  return Number(error?.status || 0) === 401
}

function setBusy(isBusy) {
  const controls = [
    els.websiteConnectBtn,
    els.refreshBtn,
    els.createGoalBtn
  ]
  for (const control of controls) {
    if (control) {
      control.disabled = isBusy
    }
  }
}

function startAutoConnectPolling() {
  if (autoConnectPollInterval || state.token || !state.pendingConnectState) {
    return
  }

  autoConnectPollInterval = setInterval(() => {
    if (document.hidden) return
    void maybeAutoFinalizeWebsiteConnect()
  }, AUTO_CONNECT_POLL_MS)
}

function stopAutoConnectPolling() {
  if (!autoConnectPollInterval) {
    return
  }

  clearInterval(autoConnectPollInterval)
  autoConnectPollInterval = null
}

function syncLoginButton() {
  const hasPending = Boolean(state.pendingConnectState)
  if (hasPending) {
    els.websiteConnectBtn.textContent = 'Restart website login'
  } else {
    els.websiteConnectBtn.textContent = 'Login via website'
  }
}

function showLoginView() {
  els.loginView.classList.remove('hidden')
  els.appView.classList.add('hidden')
  els.logoutBtn.classList.add('hidden')
  syncLoginButton()
}

function showAppView() {
  els.loginView.classList.add('hidden')
  els.appView.classList.remove('hidden')
  els.logoutBtn.classList.remove('hidden')
}

async function api(path, options = {}) {
  const { method = 'GET', body } = options
  const headers = { Accept: 'application/json' }

  if (state.token) {
    headers.Authorization = `Bearer ${state.token}`
  }
  if (body !== undefined) {
    headers['Content-Type'] = 'application/json'
  }

  let response
  try {
    response = await fetch(`${state.baseUrl}${path}`, {
      method,
      headers,
      body: body !== undefined ? JSON.stringify(body) : undefined
    })
  } catch (fetchError) {
    const error = new Error(fetchError?.message || 'Network error')
    error.status = 0
    error.endpoint = path
    throw error
  }

  const payload = await response.json().catch(() => ({}))
  if (!response.ok) {
    const error = new Error(payload?.message || `HTTP ${response.status}`)
    error.status = response.status
    error.payload = payload
    error.endpoint = path
    throw error
  }

  return payload
}

function getGoalStatus(goal) {
  return goal?.status || 'pending'
}

function renderStats() {
  const pending = state.goals.filter((goal) => getGoalStatus(goal) === 'pending').length
  const active = state.goals.filter((goal) => getGoalStatus(goal) === 'active').length
  const completed = state.goals.filter((goal) => getGoalStatus(goal) === 'completed').length

  els.pendingCount.textContent = String(pending)
  els.activeCount.textContent = String(active)
  els.completedCount.textContent = String(completed)
}

function renderUserMeta() {
  if (state.user?.role === 'parent') {
    if (els.userMeta) {
      els.userMeta.classList.add('hidden')
    }
    return
  }

  if (els.userMeta) {
    els.userMeta.classList.remove('hidden')
  }

  const streak = Number(state.currentStreak || 0)
  const lemo = Number(state.lemoBalance || 0)
  if (els.streakValue) {
    els.streakValue.textContent = streak.toLocaleString()
  }
  if (els.lemoValue) {
    els.lemoValue.textContent = lemo.toLocaleString()
  }
  if (els.userMeta) {
    els.userMeta.setAttribute('aria-label', `Streak ${streak} and Lemo ${lemo}`)
  }
}

function openGoalsWeb(status) {
  const tab = ['pending', 'active', 'completed'].includes(status) ? status : 'active'
  const url = `${state.baseUrl}/web-goals/${tab}`

  if (chrome?.tabs?.create) {
    chrome.tabs.create({ url })
  } else {
    window.open(url, '_blank')
  }
}

function bindGoalsCardLink(element, status) {
  if (!element) return

  element.addEventListener('click', () => {
    openGoalsWeb(status)
  })

  element.addEventListener('keydown', (event) => {
    if (event.key === 'Enter' || event.key === ' ') {
      event.preventDefault()
      openGoalsWeb(status)
    }
  })
}

function renderKidSelect() {
  els.kidSelect.innerHTML = ''
  const isParent = state.user?.role === 'parent'
  if (!state.kids.length) {
    const option = document.createElement('option')
    option.value = ''
    option.textContent = 'No kids found'
    els.kidSelect.appendChild(option)
    return
  }

  if (isParent) {
    const placeholder = document.createElement('option')
    placeholder.value = ''
    placeholder.textContent = 'Select kid'
    placeholder.selected = true
    els.kidSelect.appendChild(placeholder)
  }

  for (const kid of state.kids) {
    const option = document.createElement('option')
    option.value = String(kid.id)
    option.textContent = kid.name || `Kid #${kid.id}`
    els.kidSelect.appendChild(option)
  }

  if (isParent) {
    els.kidSelect.value = ''
  }
}

function renderGoalsList() {
  const isParent = state.user?.role === 'parent'
  const isKid = state.user?.role === 'kid'
  const targetStatus = isKid ? 'active' : 'pending'
  const listTitle = isKid ? 'Active Goals' : 'Pending Goals'
  const emptyText = isKid ? 'No active goals.' : 'No pending goals.'
  const listGoals = state.goals
    .filter((goal) => getGoalStatus(goal) === targetStatus)
    .slice(0, 20)

  els.goalsListTitle.textContent = listTitle

  els.pendingList.innerHTML = ''
  if (!listGoals.length) {
    const li = document.createElement('li')
    li.className = 'item'
    li.innerHTML = `<p class="itemMeta">${emptyText}</p>`
    els.pendingList.appendChild(li)
    return
  }

  for (const goal of listGoals) {
    const li = document.createElement('li')
    li.className = 'item'

    const textWrap = document.createElement('div')
    const title = document.createElement('p')
    title.className = 'itemTitle'
    title.textContent = goal.title || `Goal #${goal.id}`
    textWrap.appendChild(title)

    const childName = goal?.child?.name || goal?.child_name || 'Unknown kid'
    const meta = document.createElement('p')
    meta.className = 'itemMeta'
    if (isKid) {
      meta.textContent = `${childName} • +${Number(goal.target_lemo || 0)} Lemo • ${Number(goal.progress_lemo || 0)}/${Number(goal.target_lemo || 0)}`
    } else {
      meta.textContent = `${childName} • +${Number(goal.target_lemo || 0)} Lemo`
    }
    textWrap.appendChild(meta)

    li.appendChild(textWrap)

    if (isParent) {
      const approveBtn = document.createElement('button')
      approveBtn.type = 'button'
      approveBtn.textContent = 'Approve'
      approveBtn.addEventListener('click', async () => {
        approveBtn.disabled = true
        try {
          let approveError = null
          const approveEndpoints = [
            `/api/v1/extension/goals/${goal.id}/approve`,
            `/api/v1/goals/${goal.id}/approve`
          ]
          for (const endpoint of approveEndpoints) {
            try {
              await api(endpoint, { method: 'POST' })
              approveError = null
              break
            } catch (error) {
              approveError = error
            }
          }
          if (approveError) {
            throw approveError
          }
          setStatus('Goal approved.', 'success')
          await refreshData()
        } catch (error) {
          setStatus(describeError(error), 'error')
        } finally {
          approveBtn.disabled = false
        }
      })
      li.appendChild(approveBtn)
    }

    els.pendingList.appendChild(li)
  }
}

function deriveKidsFromGoals(goals) {
  const map = new Map()
  for (const goal of goals) {
    const id = Number(goal?.child_id || goal?.child?.id || 0)
    if (!id || map.has(id)) continue
    const name = goal?.child?.name || goal?.child_name || `Kid #${id}`
    map.set(id, { id, name, username: null, email: null, avatar_url: null })
  }
  return Array.from(map.values())
}

function normalizeCreatedGoal(createPayload, requestBody, isParent) {
  const rawGoal = createPayload?.goal
    || (Array.isArray(createPayload?.goals) ? createPayload.goals[0] : null)

  if (!rawGoal) return null

  const resolvedChildId = Number(rawGoal?.child_id || requestBody?.child_id || state.user?.id || 0)
  const kid = state.kids.find((item) => Number(item?.id || 0) === resolvedChildId)
  const childName = rawGoal?.child?.name || rawGoal?.child_name || kid?.name || 'Unknown kid'

  const normalized = {
    ...rawGoal,
    id: Number(rawGoal?.id || 0),
    child_id: resolvedChildId || null,
    title: String(rawGoal?.title || requestBody?.title || ''),
    target_lemo: Number(rawGoal?.target_lemo || requestBody?.target_lemo || 0),
    progress_lemo: Number(rawGoal?.progress_lemo || 0),
    status: String(rawGoal?.status || (isParent ? 'active' : 'pending')),
    child_name: childName
  }

  if (!normalized.child && resolvedChildId) {
    normalized.child = {
      id: resolvedChildId,
      name: childName,
      avatar_url: kid?.avatar_url || null
    }
  }

  return normalized
}

async function refreshData() {
  let goalsPayload = []
  let goalsError = null
  const goalEndpoints = ['/api/v1/extension/goals', '/api/v1/goals']
  for (const endpoint of goalEndpoints) {
    try {
      const rawGoals = await api(endpoint)
      goalsPayload = Array.isArray(rawGoals) ? rawGoals : []
      goalsError = null
      break
    } catch (error) {
      goalsError = error
    }
  }

  let familyPayload = null
  let familyError = null
  let userFallbackError = null
  try {
    familyPayload = await api('/api/v1/extension/family')
  } catch (error) {
    familyError = error
    try {
      const userPayload = await api('/api/v1/user')
      familyPayload = { user: userPayload, kids: deriveKidsFromGoals(goalsPayload) }
    } catch (userError) {
      userFallbackError = userError
    }
  }

  let metricsPayload = null
  try {
    metricsPayload = await api('/api/v1/extension/metrics')
  } catch (error) {
    // Fallback for older servers while rolling out new endpoint.
    let balancePayload = null
    let streakPayload = null
    try {
      balancePayload = await api('/api/v1/balance')
    } catch (_) {
    }
    try {
      streakPayload = await api('/api/v1/streaks')
    } catch (_) {
    }

    metricsPayload = {
      balance: Number(balancePayload?.balance || 0),
      current_streak: Number(streakPayload?.current_streak || 0)
    }
  }

  const allErrors = [goalsError, familyError, userFallbackError].filter(Boolean)

  if (!familyPayload && !goalsPayload.length) {
    const unauthorized = allErrors.find((err) => isUnauthorizedError(err))
    if (unauthorized) {
      throw unauthorized
    }
    if (allErrors.length) {
      throw allErrors[0]
    }
  }

  state.goals = goalsPayload
  state.kids = Array.isArray(familyPayload?.kids) ? familyPayload.kids : deriveKidsFromGoals(goalsPayload)
  state.user = familyPayload?.user || state.user || null
  state.lemoBalance = Number(metricsPayload?.balance || 0)
  state.currentStreak = Number(metricsPayload?.current_streak || 0)

  els.userLine.textContent = `${state.user?.name || 'User'} (${state.user?.role || 'unknown'})`
  const canCreateGoal = state.user?.role === 'parent' || state.user?.role === 'kid'
  const isParent = state.user?.role === 'parent'
  els.createGoalCard.classList.toggle('hidden', !canCreateGoal)
  els.kidField.classList.toggle('hidden', !isParent)

  renderStats()
  renderUserMeta()
  renderKidSelect()
  renderGoalsList()

  return {
    partial: allErrors.length > 0,
    message: allErrors.length > 0 ? describeError(allErrors[0]) : ''
  }
}

async function saveSession() {
  await storageSet({
    [STORAGE_KEYS.baseUrl]: state.baseUrl,
    [STORAGE_KEYS.token]: state.token,
    [STORAGE_KEYS.user]: state.user
  })
}

async function clearSession() {
  state.token = ''
  state.user = null
  state.kids = []
  state.goals = []
  state.currentStreak = 0
  state.lemoBalance = 0
  await storageRemove([STORAGE_KEYS.token, STORAGE_KEYS.user])
}

async function savePendingConnect(stateValue, expiresAtValue) {
  state.pendingConnectState = String(stateValue || '')
  state.pendingConnectExpiresAt = String(expiresAtValue || '')
  await storageSet({
    [STORAGE_KEYS.baseUrl]: state.baseUrl,
    [STORAGE_KEYS.pendingConnectState]: state.pendingConnectState,
    [STORAGE_KEYS.pendingConnectExpiresAt]: state.pendingConnectExpiresAt
  })
  syncLoginButton()
}

async function clearPendingConnect() {
  stopAutoConnectPolling()
  state.pendingConnectState = ''
  state.pendingConnectExpiresAt = ''
  await storageRemove([STORAGE_KEYS.pendingConnectState, STORAGE_KEYS.pendingConnectExpiresAt])
  syncLoginButton()
}

async function restorePendingConnect() {
  const saved = await storageGet([STORAGE_KEYS.pendingConnectState, STORAGE_KEYS.pendingConnectExpiresAt])
  state.pendingConnectState = String(saved[STORAGE_KEYS.pendingConnectState] || '')
  state.pendingConnectExpiresAt = String(saved[STORAGE_KEYS.pendingConnectExpiresAt] || '')

  if (state.pendingConnectExpiresAt) {
    const expiresTs = Date.parse(state.pendingConnectExpiresAt)
    if (Number.isFinite(expiresTs) && expiresTs <= Date.now()) {
      await clearPendingConnect()
    }
  }
}

async function startWebsiteConnect() {
  state.baseUrl = normalizeBaseUrl(state.baseUrl) || 'https://holdmylemonade.com'

  try {
    setBusy(true)
    setStatus('Opening website sign-in...')

    const payload = await api('/api/v1/extension/connect/init', { method: 'POST' })
    const connectUrl = String(payload?.connect_url || '')
    const connectState = String(payload?.state || '')
    const expiresAt = String(payload?.expires_at || '')

    if (!connectUrl || !connectState) {
      throw new Error('Invalid connect response.')
    }

    let connectUrlWithExtension = connectUrl
    const runtimeId = String(chrome?.runtime?.id || '')
    if (runtimeId) {
      try {
        const url = new URL(connectUrl)
        url.searchParams.set('ext_id', runtimeId)
        connectUrlWithExtension = url.toString()
      } catch (_) {
        const glue = connectUrl.includes('?') ? '&' : '?'
        connectUrlWithExtension = `${connectUrl}${glue}ext_id=${encodeURIComponent(runtimeId)}`
      }
    }

    await savePendingConnect(connectState, expiresAt)

    if (chrome?.tabs?.create) {
      chrome.tabs.create({ url: connectUrlWithExtension })
    } else {
      window.open(connectUrlWithExtension, '_blank')
    }

    setStatus('Approve in website tab. Popup will continue automatically.')
  } catch (error) {
    setStatus(describeError(error), 'error')
  } finally {
    setBusy(false)
  }
}

async function finalizeWebsiteConnect(options = {}) {
  const silentPending = Boolean(options?.silentPending)
  const useBusy = options?.useBusy !== false

  if (!state.pendingConnectState) {
    await restorePendingConnect()
  }

  if (!state.pendingConnectState) {
    setStatus('No pending website sign-in request. Start again.', 'error')
    return
  }

  try {
    if (useBusy) {
      setBusy(true)
    }
    if (!silentPending) {
      setStatus('Checking website approval...')
    }

    const payload = await api(`/api/v1/extension/connect/poll?state=${encodeURIComponent(state.pendingConnectState)}`)
    const status = String(payload?.status || '')

    if (status === 'pending') {
      if (!silentPending) {
        setStatus('Still waiting for approval in website tab.')
      }
      return { status: 'pending' }
    }

    if (status !== 'approved') {
      throw new Error(payload?.message || 'Sign-in request not approved.')
    }

    const token = String(payload?.token || '')
    if (!token) {
      throw new Error('Missing token in connect response.')
    }

    state.token = token
    state.user = payload?.user || null

    await saveSession()
    await clearPendingConnect()
    showAppView()

    const result = await refreshData()
    if (result?.partial) {
      setStatus(`Signed in via website with limited data: ${result.message}`)
    } else {
      setStatus('Signed in via website.', 'success')
    }
    return { status: 'approved' }
  } catch (error) {
    if (Number(error?.status || 0) === 410 || Number(error?.status || 0) === 409) {
      await clearPendingConnect()
    }
    setStatus(describeError(error), 'error')
    return { status: 'error' }
  } finally {
    if (useBusy) {
      setBusy(false)
    }
  }
}

async function maybeAutoFinalizeWebsiteConnect() {
  if (autoFinalizeInFlight || state.token || !state.pendingConnectState) {
    return
  }

  autoFinalizeInFlight = true
  try {
    const result = await finalizeWebsiteConnect({
      silentPending: true,
      useBusy: false
    })

    if (result?.status === 'pending' && state.pendingConnectState) {
      if (!els.statusText.classList.contains('error')) {
        setStatus('Waiting for website approval. It will sync automatically.')
      }
      startAutoConnectPolling()
      return
    }

    if (!state.pendingConnectState || state.token || result?.status === 'approved') {
      stopAutoConnectPolling()
    }
  } finally {
    autoFinalizeInFlight = false
  }
}

async function attemptAutoLogin() {
  const saved = await storageGet([STORAGE_KEYS.baseUrl, STORAGE_KEYS.token, STORAGE_KEYS.user])
  state.baseUrl = normalizeBaseUrl(saved[STORAGE_KEYS.baseUrl]) || state.baseUrl
  state.token = saved[STORAGE_KEYS.token] || ''
  state.user = saved[STORAGE_KEYS.user] || null
  await restorePendingConnect()

  if (!state.token) {
    showLoginView()
    if (state.pendingConnectState) {
      setStatus('Website sign-in started. Finishing automatically...')
      await maybeAutoFinalizeWebsiteConnect()
      if (!state.token && state.pendingConnectState && !els.statusText.classList.contains('error')) {
        setStatus('Waiting for website approval. It will sync automatically.')
      }
      if (!state.token && state.pendingConnectState) {
        startAutoConnectPolling()
      }
    } else {
      setStatus('Login via website to continue.')
    }
    return
  }

  try {
    setBusy(true)
    showAppView()
    const result = await refreshData()
    if (result?.partial) {
      setStatus(`Connected with limited data: ${result.message}`)
    } else {
      setStatus('Connected.', 'success')
    }
  } catch (error) {
    if (isUnauthorizedError(error)) {
      await clearSession()
      showLoginView()
      setStatus('Session expired. Please sign in again.', 'error')
      return
    }

    showAppView()
    setStatus(describeError(error), 'error')
  } finally {
    setBusy(false)
  }
}

async function logout() {
  try {
    if (state.token) {
      await api('/api/v1/auth/logout', { method: 'POST' })
    }
  } catch (_) {
  }

  await clearSession()
  await clearPendingConnect()
  showLoginView()
  setStatus('Logged out.')
}

async function createGoal() {
  const isParent = state.user?.role === 'parent'
  const childId = Number(els.kidSelect.value || 0)
  const title = String(els.goalTitleInput.value || '').trim()
  const targetLemo = Number(els.goalLemoInput.value || 0)

  if (!title || targetLemo < 1 || (isParent && !childId)) {
    setStatus(isParent ? 'Fill kid, title, and valid Lemo amount.' : 'Fill title and valid Lemo amount.', 'error')
    return
  }

  try {
    setBusy(true)
    const body = {
      title,
      target_lemo: targetLemo
    }
    if (isParent) {
      body.child_id = childId
    }

    let createError = null
    let createPayload = null
    const createEndpoints = ['/api/v1/extension/goals', '/api/v1/goals']
    for (const endpoint of createEndpoints) {
      try {
        createPayload = await api(endpoint, { method: 'POST', body })
        createError = null
        break
      } catch (error) {
        createError = error
      }
    }
    if (createError) {
      throw createError
    }

    els.goalTitleInput.value = ''
    els.goalLemoInput.value = '1'
    if (isParent) {
      els.kidSelect.value = ''
    }

    const createdGoal = normalizeCreatedGoal(createPayload, body, isParent)
    if (createdGoal?.id) {
      state.goals = [createdGoal, ...state.goals.filter((goal) => Number(goal?.id || 0) !== createdGoal.id)]
      renderStats()
      renderGoalsList()
    }

    try {
      const result = await refreshData()
      if (result?.partial) {
        setStatus(`Goal created. Updated with limited data: ${result.message}`, 'success')
      } else {
        setStatus('Goal created and refreshed.', 'success')
      }
    } catch (refreshError) {
      setStatus(`Goal created, but refresh failed: ${describeError(refreshError)}`)
    }
  } catch (error) {
    setStatus(describeError(error), 'error')
  } finally {
    setBusy(false)
  }
}

els.websiteConnectBtn.addEventListener('click', () => {
  startWebsiteConnect()
})

document.addEventListener('visibilitychange', () => {
  if (!document.hidden) {
    void maybeAutoFinalizeWebsiteConnect()
  }
})

els.logoutBtn.addEventListener('click', () => {
  logout()
})

els.refreshBtn.addEventListener('click', async () => {
  try {
    setBusy(true)
    setStatus('Refreshing...')
    const result = await refreshData()
    if (result?.partial) {
      setStatus(`Updated with limited data: ${result.message}`)
    } else {
      setStatus('Updated.', 'success')
    }
  } catch (error) {
    if (isUnauthorizedError(error)) {
      await clearSession()
      showLoginView()
      setStatus('Session expired. Please sign in again.', 'error')
      return
    }

    setStatus(describeError(error), 'error')
  } finally {
    setBusy(false)
  }
})

els.createGoalBtn.addEventListener('click', () => {
  createGoal()
})

bindGoalsCardLink(els.openPendingGoalsCard, 'pending')
bindGoalsCardLink(els.openActiveGoalsCard, 'active')
bindGoalsCardLink(els.openCompletedGoalsCard, 'completed')

attemptAutoLogin()
