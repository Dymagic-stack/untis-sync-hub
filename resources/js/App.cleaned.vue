<script setup>
import { computed, onMounted, ref, watch, onBeforeUnmount } from 'vue'

const runtimeConfig = window.ATIW_CONFIG || {}
const validModes = ['sync', 'moodle', 'webuntis']
const initialMode = validModes.includes(runtimeConfig.frontendMode) ? runtimeConfig.frontendMode : 'webuntis'

const appLogoUrl = runtimeConfig.appLogoUrl || ''
const syncCompactLogoUrl = '/logos/ash-mark.svg'
const uiIcons = {
  home: '/icons/home_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  sync: '/icons/sync_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  refresh: '/icons/refresh_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  checkCircle: '/icons/check_circle_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  settings: '/icons/settings_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  logout: '/icons/logout_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  menu: '/icons/menu_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  menuOpen: '/icons/menu_open_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  search: '/icons/search_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  filter: '/icons/filter_alt_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  arrowUp: '/icons/arrow_back_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  arrowDown: '/icons/arrow_drop_down_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  chevronRight: '/icons/chevron_right_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  close: '/icons/close_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  delete: '/icons/delete_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
  more: '/icons/more_vert_24dp_E3E3E3_FILL0_wght400_GRAD0_opsz24.svg',
}

const mode = ref(initialMode)
const isAuthenticated = ref(false)
const role = ref('student')
const loginForm = ref({ username: '', password: '', role: 'student' })
const loginError = ref('')
const api = (runtimeConfig.apiBaseUrl || '/api/sync-hub').replace(/\/$/, '')
const activeMenu = ref('Heute')
const dashboard = ref({ stats: {}, classes: [], absences: [] })
const timetable = ref([])
const classes = ref([])
const subjects = ref([])
const rooms = ref([])
const students = ref([])
const moodleAbsences = ref([])
const comparison = ref({ only_in_webuntis: [], only_in_moodle: [], status_differences: [], matching_records: [], webuntis_count: 0, moodle_count: 0, matching_count: 0, status_difference_count: 0 })
const logs = ref([])
const changes = ref([])
const studentFilter = ref('')
const moodleOpen = ref(false)
const absenceOpen = ref(false)
const lessonOpen = ref(false)
const notice = ref('')
const mobileMenuOpen = ref(false)
const syncDrawerCollapsed = ref(false)
const syncSection = ref('dashboard')
const syncRowSearch = ref('')
const syncListOpen = ref(true)
const syncSortKey = ref('className')
const syncSortDirection = ref('asc')
const syncTokenKey = 'syncHubAdminToken'
const syncLoginForm = ref({ username: '', password: '' })
const syncLoginError = ref('')
const syncAuthPending = ref(false)
const syncRunPending = ref(false)
const syncAuthenticated = ref(mode.value !== 'sync')
const selectedSyncRow = ref(null)
const reminderRecipient = ref('fachkraft@atiw-demo.local')
const reminderMessage = ref('Bitte Abweichung prüfen und auf der Zielplattform nachtragen.')
const reminderPending = ref(false)
const reminderNotice = ref('')
const deltaContext = ref(null)
const moodleView = ref('start')

const days = ['Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag']
const moodleCourseAreas = [
  { label: 'Gastzugang', count: 2 },
  { label: 'Aktuelles', count: 1 },
  { label: 'Berufsfachschule', count: 6 },
  { label: 'FST-Klassen', count: 10 },
  { label: 'FIS-Klassen', count: 11 },
  { label: 'FID-Klassen', count: 1 },
  { label: 'SI-Klassen', count: 4 },
  { label: 'SE-Klassen', count: 5 },
  { label: 'EGS-Klassen', count: 4 },
  { label: 'MI-Klassen', count: 5 },
  { label: 'IK-Klassen', count: 6 },
  { label: 'Ausbildungsbegleitender Bachelor', count: 37 },
  { label: 'Verwaltung', count: 2 },
  { label: 'Verschiedenes', count: 4 },
]

const webuntisSidebarItems = [
  { key: 'Heute', label: 'Heute', icon: uiIcons.home },
  { key: 'Übersicht', label: 'Übersicht', icon: uiIcons.menu },
  { key: 'Mein Stundenplan', label: 'Mein Stundenplan', icon: uiIcons.settings },
  { key: 'Weitere Stundenpläne', label: 'Weitere Stundenpläne', icon: uiIcons.more },
  { key: 'Abwesenheiten', label: 'Abwesenheiten', icon: uiIcons.filter },
  { key: 'Hausaufgaben', label: 'Hausaufgaben', icon: uiIcons.checkCircle },
]

const STATUS_NACHFRAGEBEDARF = 'NACHFRAGEBEDARF'
const STATUS_ABGEMELDET_OHNE_ATTEST = 'ABGEMELDET_OHNE_ATTEST'
const STATUS_ABGEMELDET_MIT_ATTEST = 'ABGEMELDET_MIT_ATTEST'

const absenceStatusOptions = [
  { value: STATUS_NACHFRAGEBEDARF, label: 'Nachfragebedarf' },
  { value: STATUS_ABGEMELDET_OHNE_ATTEST, label: 'Abgemeldet ohne Attest' },
  { value: STATUS_ABGEMELDET_MIT_ATTEST, label: 'Abgemeldet mit Attest' },
]

function normalizeAbsenceStatus(value) {
  const raw = String(value || '').trim().toUpperCase()
  if (!raw) return STATUS_NACHFRAGEBEDARF

  const lookup = {
    UNCONFIRMED: STATUS_NACHFRAGEBEDARF,
    CONFIRMED: STATUS_ABGEMELDET_OHNE_ATTEST,
    EXCUSED: STATUS_ABGEMELDET_MIT_ATTEST,
    NACHFRAGEBEDARF: STATUS_NACHFRAGEBEDARF,
    ABGEMELDET_OHNE_ATTEST: STATUS_ABGEMELDET_OHNE_ATTEST,
    ABGEMELDET_MIT_ATTEST: STATUS_ABGEMELDET_MIT_ATTEST,
  }

  return lookup[raw] || STATUS_NACHFRAGEBEDARF
}

function statusLabel(statusValue) {
  const normalized = normalizeAbsenceStatus(statusValue)
  return absenceStatusOptions.find(option => option.value === normalized)?.label || 'Nachfragebedarf'
}

function statusBadgeClass(statusValue) {
  const normalized = normalizeAbsenceStatus(statusValue)
  if (normalized === STATUS_ABGEMELDET_MIT_ATTEST) return 'badge-success'
  if (normalized === STATUS_ABGEMELDET_OHNE_ATTEST) return 'badge-accent'
  return 'badge-warning'
}

const syncNavItems = [
  { key: 'dashboard', label: 'Dashboard', icon: uiIcons.home },
  { key: 'deltas', label: 'Deltas', icon: uiIcons.sync },
  { key: 'logs', label: 'Sync-Logs', icon: uiIcons.refresh },
]

const isTeacherRole = computed(() => role.value === 'teacher')
const canAccessSyncHub = computed(() => true)

function syncAuthHeaders() {
  const token = sessionStorage.getItem(syncTokenKey)
  if (!token) {
    return {}
  }
  return { Authorization: `Bearer ${token}` }
}

async function checkSyncSession() {
  if (mode.value !== 'sync') {
    syncAuthenticated.value = true
    return true
  }

  const token = sessionStorage.getItem(syncTokenKey)
  if (!token) {
    syncAuthenticated.value = false
    return false
  }

  try {
    const response = await fetch(`${api}/admin/me`, { headers: syncAuthHeaders() })
    syncAuthenticated.value = response.ok
    return response.ok
  } catch {
    syncAuthenticated.value = false
    return false
  }
}

async function loginSyncHub() {
  syncAuthPending.value = true
  syncLoginError.value = ''

  try {
    const response = await fetch(`${api}/admin/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(syncLoginForm.value),
    })

    if (!response.ok) {
      syncLoginError.value = 'Anmeldung fehlgeschlagen. Zugangsdaten prüfen.'
      return
    }

    const payload = await response.json()
    if (!payload?.token) {
      syncLoginError.value = 'Login konnte nicht abgeschlossen werden.'
      return
    }

    sessionStorage.setItem(syncTokenKey, payload.token)
    syncAuthenticated.value = true
    syncLoginForm.value.password = ''
    await loadData()
  } catch {
    syncLoginError.value = 'Login derzeit nicht möglich.'
  } finally {
    syncAuthPending.value = false
  }
}

async function logoutSyncHub() {
  try {
    await fetch(`${api}/admin/logout`, { method: 'POST', headers: syncAuthHeaders() })
  } catch {
    // no-op
  }

  sessionStorage.removeItem(syncTokenKey)
  syncAuthenticated.value = false
  syncSection.value = 'dashboard'
  syncLoginForm.value.password = ''
}

async function loadData() {
  try {
    const fetchJson = async url => {
      const response = await fetch(url)
      if (!response.ok) throw new Error(`HTTP ${response.status}`)
      return response.json()
    }
    const [dash, lessons, klass, fach, raum, schueler, moodle, vergleich, logData, changeData] = await Promise.all([
      fetchJson(`${api}/dashboard`), fetchJson(`${api}/timetable`),
      fetchJson(`${api}/classes`), fetchJson(`${api}/subjects`),
      fetchJson(`${api}/rooms`), fetchJson(`${api}/students`),
      fetchJson(`${api}/moodle/absences`), fetchJson(`${api}/comparison`),
      fetchJson(`${api}/sync/logs`), fetchJson(`${api}/sync/changes`),
    ])
    dashboard.value = dash
    timetable.value = lessons.lessons || []
    classes.value = klass
    subjects.value = fach
    rooms.value = raum
    students.value = schueler.students || []
    moodleAbsences.value = moodle
    comparison.value = vergleich
    logs.value = logData
    changes.value = changeData
    return true
  } catch {
    notice.value = 'Daten konnten nicht geladen werden.'
    return false
  }
}

function handleModalKeydown(event) {
  if (event.key === 'Escape' && selectedSyncRow.value) {
    closeSyncDetails()
  }
}

onMounted(async () => {
  window.addEventListener('keydown', handleModalKeydown)
  if (mode.value === 'moodle') {
    role.value = 'teacher'
    isAuthenticated.value = true
  }
  const hasSyncAccess = await checkSyncSession()
  if (mode.value !== 'sync' || hasSyncAccess) {
    await loadData()
  }
  await loadSeating()
  if (!Object.keys(seating.value).length) seating.value = initialSeatMap()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', handleModalKeydown)
})

const visibleStudents = computed(() => {
  const needle = studentFilter.value.toLowerCase()
  return students.value.filter(s => `${s.name} ${s.className} ${s.trackCode}`.toLowerCase().includes(needle)).slice(0, 100)
})

function lessonForDay(dayIndex) {
  const names = ['MONDAY','TUESDAY','WEDNESDAY','THURSDAY','FRIDAY']
  return timetable.value.find(lesson => lesson.timeSlot?.dayOfWeek === names[dayIndex])
}

async function createAbsence(event) {
  const payload = Object.fromEntries(new FormData(event.currentTarget))
  const response = await fetch(`${api}/absences`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
  if (response.ok) { absenceOpen.value = false; await loadData(); notice.value = 'Fehlzeit synchronisiert.' }
}

async function createMoodleAbsence(event) {
  const form = new FormData(event.currentTarget)
  const payload = {
    student_name: form.get('student_name'),
    class_name: form.get('class_name'),
    date: form.get('date'),
    reason: form.get('reason'),
    status: form.get('status'),
  }
  const response = await fetch(`${api}/moodle/absences`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
  if (response.ok) { moodleOpen.value = false; await loadData(); notice.value = 'Moodle-Fehlzeit gespeichert.' }
}

async function createLesson(event) {
  const payload = Object.fromEntries(new FormData(event.currentTarget))
  const response = await fetch(`${api}/lessons`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
  if (response.ok) { lessonOpen.value = false; await loadData(); notice.value = 'Stunde synchronisiert.' }
}

async function triggerSync() {
  if (syncRunPending.value) {
    return
  }

  syncRunPending.value = true
  try {
    const response = await fetch(`${api}/sync`, { method: 'POST' })
    if (!response.ok) throw new Error(`HTTP ${response.status}`)
    if (await loadData()) {
      notice.value = 'Synchronisation abgeschlossen.'
    }
  } catch {
    notice.value = 'Synchronisation konnte nicht gestartet werden.'
  } finally {
    syncRunPending.value = false
  }
}

async function deleteAbsence(absence) {
  if (confirm(`Fehlzeit von ${absence.studentName} löschen?`)) {
    await fetch(`${api}/absences/${absence.id}`, { method: 'DELETE' })
    await loadData()
  }
}

const seatingClass = ref('FIA25A')
const seating = ref({})
const draggedStudentId = ref('')
const selectedSeatAbsence = ref(null)
const selectedSeatStudentId = ref('')
const seatingAbsenceDate = ref(new Date().toISOString().slice(0, 10))

async function loadSeating() {
  const response = await fetch(`/api/sync-hub/seating/${encodeURIComponent(seatingClass.value)}`)
  if (response.ok) seating.value = (await response.json()).seats || {}
}

const seatingStudents = computed(() => students.value.filter(student => student.className === seatingClass.value))

function studentById(id) {
  return students.value.find(student => student.id === id)
}

function initialSeatMap() {
  const map = {}
  seatingStudents.value.forEach((student, index) => { map[`seat-${index + 1}`] = student.id })
  return map
}

async function saveSeating() {
  await fetch(`/api/sync-hub/seating/${encodeURIComponent(seatingClass.value)}`, {
    method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ seats: seating.value }),
  })
  notice.value = 'Sitzplan gespeichert.'
}

function dragStudent(event, studentId) {
  if (!isTeacherRole.value) {
    event.preventDefault()
    return
  }

  draggedStudentId.value = studentId
  event.dataTransfer.effectAllowed = 'move'
}

function dropStudent(event, seatNumber) {
  if (!isTeacherRole.value) {
    return
  }

  event.preventDefault()
  if (!draggedStudentId.value) return
  moveStudentToSeat(draggedStudentId.value, seatNumber)
  draggedStudentId.value = ''
}

function moveStudentToSeat(studentId, seatNumber) {
  const targetSeat = `seat-${seatNumber}`
  const occupant = seating.value[targetSeat]
  const sourceSeat = Object.keys(seating.value).find(seat => seating.value[seat] === studentId)
  const next = { ...seating.value }
  if (occupant) {
    if (sourceSeat) next[sourceSeat] = occupant
  } else if (sourceSeat) {
    delete next[sourceSeat]
  }
  next[targetSeat] = studentId
  seating.value = next
}

function chooseSeatStudent(studentId) {
  selectedSeatStudentId.value = studentId
}

function placeSelectedStudent(seatNumber) {
  if (!isTeacherRole.value || !selectedSeatStudentId.value) {
    return
  }
  moveStudentToSeat(selectedSeatStudentId.value, seatNumber)
}

function studentHasAbsence(studentName) {
  return moodleAbsences.value.find(absence => {
    return absence.student_name === studentName
      && absence.class_name === seatingClass.value
      && absence.date === seatingAbsenceDate.value
  })
}

async function uploadStudentPhoto(event, studentId) {
  if (!isTeacherRole.value) {
    return
  }

  const file = event.target.files?.[0]
  if (!file) return
  const reader = new FileReader()
  reader.onload = async () => {
    await fetch(`/api/sync-hub/students/${encodeURIComponent(studentId)}/photo`, {
      method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ photoUrl: reader.result }),
    })
    await loadData()
  }
  reader.readAsDataURL(file)
}

watch(seatingClass, async () => {
  await loadSeating()
  if (!Object.keys(seating.value).length) seating.value = initialSeatMap()
})

function hashPseudoId(input) {
  let hash = 0
  for (let i = 0; i < input.length; i++) {
    hash = ((hash << 5) - hash) + input.charCodeAt(i)
    hash |= 0
  }
  const hex = Math.abs(hash).toString(16).padStart(8, '0')
  return `${hex.slice(0, 4)}${hex.slice(4, 8)}-${hex.slice(0, 3)}ec`
}

function toGermanDate(value) {
  if (!value) return ''
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) {
    const isoMatch = String(value).match(/^(\d{4})-(\d{2})-(\d{2})$/)
    if (!isoMatch) return String(value)
    return `${isoMatch[3]}.${isoMatch[2]}.${isoMatch[1]}`
  }
  return parsed.toLocaleDateString('de-DE')
}

function formatGermanPeriod(periodValue) {
  if (!periodValue) return 'n/a'
  const value = String(periodValue).trim()
  const rangeMatch = value.match(/^(\d{4}-\d{2}-\d{2})\s*-\s*(\d{4}-\d{2}-\d{2})$/)
  if (rangeMatch) {
    return `${toGermanDate(rangeMatch[1])} - ${toGermanDate(rangeMatch[2])}`
  }
  return toGermanDate(value)
}

function relativeLastSync() {
  const stamp = logs.value?.[0]?.created_at
  if (!stamp) return 'Vor wenigen Min.'
  const then = new Date(stamp).getTime()
  if (Number.isNaN(then)) return 'Vor wenigen Min.'
  const diffMinutes = Math.max(1, Math.floor((Date.now() - then) / 60000))
  if (diffMinutes < 60) return `Vor ${diffMinutes} Min.`
  const hours = Math.floor(diffMinutes / 60)
  if (hours < 24) return `Vor ${hours} Std.`
  return `Vor ${Math.floor(hours / 24)} Tag(en)`
}

const syncTableRows = computed(() => {
  const webuntisOnly = (comparison.value.only_in_webuntis || []).map((item, index) => ({
    id: `wu-${index}-${item.id || item.studentName || item.date}`,
    pseudo: hashPseudoId(`${item.id || item.studentName || ''}-${item.className || ''}-${item.date || ''}-${index}`),
    className: item.className || 'n/a',
    date: item.date,
    period: formatGermanPeriod(item.date),
    status: 'Nur WebUntis',
    targetText: 'In Moodle nachtragen',
    targetMode: 'moodle',
    scenario: 'webuntis_only',
    studentName: item.studentName || null,
    webuntisStatus: normalizeAbsenceStatus(item.status),
    moodleStatus: null,
  }))

  const moodleOnly = (comparison.value.only_in_moodle || []).map((item, index) => ({
    id: `mo-${index}-${item.id || item.student_name || item.date}`,
    pseudo: hashPseudoId(`${item.id || item.student_name || ''}-${item.class_name || ''}-${item.date || ''}-${index}`),
    className: item.class_name || 'n/a',
    date: item.date,
    period: formatGermanPeriod(item.date),
    status: 'Nur Moodle',
    targetText: 'In WebUntis prüfen',
    targetMode: 'webuntis',
    scenario: 'moodle_only',
    studentName: item.student_name || null,
    webuntisStatus: null,
    moodleStatus: normalizeAbsenceStatus(item.status),
  }))

  const changed = (comparison.value.status_differences || []).map((item, index) => ({
    id: `st-${index}-${item.key || item.student_name || item.date}`,
    pseudo: hashPseudoId(`${item.key || item.student_name || ''}-${item.date || ''}-${index}`),
    className: item.class_name || item.className || 'n/a',
    date: item.date,
    period: formatGermanPeriod(item.date),
    status: 'Statusabweichung',
    targetText: 'In WebUntis prüfen',
    targetMode: 'webuntis',
    scenario: 'status_diff',
    studentName: item.student_name || null,
    webuntisStatus: normalizeAbsenceStatus(item.webuntis_status),
    moodleStatus: normalizeAbsenceStatus(item.moodle_status),
  }))

  const matched = (comparison.value.matching_records || []).map((item, index) => ({
    id: `ok-${index}-${item.key || item.student_name || item.date}`,
    pseudo: hashPseudoId(`${item.key || item.student_name || ''}-${item.date || ''}-${index}`),
    className: item.class_name || item.className || 'n/a',
    date: item.date,
    period: formatGermanPeriod(item.date),
    status: 'Synchron',
    targetText: 'In WebUntis prüfen',
    targetMode: 'webuntis',
    scenario: 'matching',
    studentName: item.student_name || null,
    webuntisStatus: normalizeAbsenceStatus(item.webuntis_status),
    moodleStatus: normalizeAbsenceStatus(item.moodle_status),
  }))

  return [...webuntisOnly, ...moodleOnly, ...changed, ...matched]
})

function interleaveRows(groups, limit) {
  const result = []
  let index = 0
  while (result.length < limit) {
    let pushed = false
    for (const group of groups) {
      if (group[index]) {
        result.push(group[index])
        pushed = true
        if (result.length >= limit) {
          break
        }
      }
    }
    if (!pushed) {
      break
    }
    index += 1
  }
  return result
}

function syncDeviationSummary(row) {
  if (!row) return ''
  if (row.scenario === 'webuntis_only') {
    return `Eintrag existiert nur in WebUntis (${statusLabel(row.webuntisStatus)}). In Moodle fehlt der Datensatz.`
  }
  if (row.scenario === 'moodle_only') {
    return `Eintrag existiert nur in Moodle (${statusLabel(row.moodleStatus)}). In WebUntis fehlt der Datensatz.`
  }
  if (row.scenario === 'status_diff') {
    return `Statusabweichung: WebUntis=${statusLabel(row.webuntisStatus)}, Moodle=${statusLabel(row.moodleStatus)}.`
  }
  return `Eintrag ist auf beiden Plattformen synchron (${statusLabel(row.webuntisStatus || row.moodleStatus)}).`
}

function openSyncDetails(row) {
  selectedSyncRow.value = row
  deltaContext.value = row
  reminderNotice.value = ''

  if (row.className && row.className !== 'n/a') {
    seatingClass.value = row.className
  }
}

async function sendSyncReminder() {
  if (!selectedSyncRow.value) {
    return
  }

  reminderPending.value = true
  reminderNotice.value = ''

  try {
    const response = await fetch(`${api}/reminders`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        recipient: reminderRecipient.value,
        message: reminderMessage.value,
        entry: {
          pseudo: selectedSyncRow.value.pseudo,
          className: selectedSyncRow.value.className,
          period: selectedSyncRow.value.period,
          status: selectedSyncRow.value.status,
          scenario: selectedSyncRow.value.scenario,
          targetMode: selectedSyncRow.value.targetMode,
          webuntisStatus: selectedSyncRow.value.webuntisStatus || null,
          moodleStatus: selectedSyncRow.value.moodleStatus || null,
          studentName: selectedSyncRow.value.studentName || null,
        },
      }),
    })

    const payload = await response.json().catch(() => ({}))
    if (!response.ok) {
      reminderNotice.value = payload?.message || 'Erinnerung konnte nicht gesendet werden.'
      return
    }

    reminderNotice.value = payload?.message || 'Erinnerung wurde gesendet.'
  } catch {
    reminderNotice.value = 'Erinnerung konnte nicht gesendet werden.'
  } finally {
    reminderPending.value = false
  }
}

const visibleSyncRows = computed(() => {
  if (syncSection.value === 'dashboard') {
    return interleaveRows([
      syncTableRows.value.filter(row => row.scenario === 'status_diff'),
      syncTableRows.value.filter(row => row.scenario === 'webuntis_only'),
      syncTableRows.value.filter(row => row.scenario === 'moodle_only'),
      syncTableRows.value.filter(row => row.scenario === 'matching'),
    ], 14)
  }
  if (syncSection.value === 'deltas') {
    return syncTableRows.value
  }
  return []
})

const filteredSyncRows = computed(() => {
  const needle = syncRowSearch.value.trim().toLowerCase()
  if (!needle) return visibleSyncRows.value

  return visibleSyncRows.value.filter(row => {
    return [
      row.pseudo,
      row.className,
      row.period,
      row.status,
      row.targetText,
      row.studentName,
      statusLabel(row.webuntisStatus),
      statusLabel(row.moodleStatus),
    ].some(value => String(value || '').toLowerCase().includes(needle))
  })
})

const sortedSyncRows = computed(() => {
  const rows = [...filteredSyncRows.value]
  const key = syncSortKey.value
  const direction = syncSortDirection.value === 'desc' ? -1 : 1

  return rows.sort((a, b) => {
    const left = String(a?.[key] ?? '').toLowerCase()
    const right = String(b?.[key] ?? '').toLowerCase()
    return left.localeCompare(right, 'de', { numeric: true }) * direction
  })
})

const openDeltaCount = computed(() => {
  return (comparison.value.only_in_webuntis?.length || 0)
    + (comparison.value.only_in_moodle?.length || 0)
    + (comparison.value.status_differences?.length || 0)
})

const syncedCount = computed(() => comparison.value.matching_count || 0)
const lastSyncLabel = computed(() => relativeLastSync())
const syncTotalCount = computed(() => openDeltaCount.value + syncedCount.value)
const syncCoveragePercent = computed(() => {
  if (!syncTotalCount.value) return 100
  return Math.round((syncedCount.value / syncTotalCount.value) * 100)
})
const syncOpenPercent = computed(() => {
  if (!syncTotalCount.value) return 0
  return Math.round((openDeltaCount.value / syncTotalCount.value) * 100)
})
const syncKpiRelationshipText = computed(() => {
  return `${syncedCount.value} von ${syncTotalCount.value || 0} Einträgen sind synchronisiert`
})

const untisAbsenceTab = ref('Meine Abwesenheiten')
const untisClassFilter = ref('Alle')
const untisStatusFilter = ref('Alle')
const untisAbsenceSearch = ref('')
const webuntisAbsenceListOpen = ref(true)
const moodleAbsenceSearch = ref('')
const moodleAbsenceListOpen = ref(true)
const expandedMoodleAbsenceId = ref(null)

const untisAbsences = computed(() => {
  const search = untisAbsenceSearch.value.toLowerCase()
  return (dashboard.value.absences || []).filter(absence => {
    const matchesClass = untisClassFilter.value === 'Alle' || absence.className === untisClassFilter.value
    const matchesStatus = untisStatusFilter.value === 'Alle' || absence.status === untisStatusFilter.value
    const matchesSearch = !search || `${absence.studentName} ${absence.reason} ${absence.className}`.toLowerCase().includes(search)
    return matchesClass && matchesStatus && matchesSearch
  })
})

const filteredMoodleAbsences = computed(() => {
  const needle = moodleAbsenceSearch.value.trim().toLowerCase()
  return moodleAbsences.value.filter(item => {
    if (item.class_name !== seatingClass.value) return false
    if (!needle) return true

    return [
      item.student_name,
      item.reason,
      item.date,
      statusLabel(item.status),
      item.status,
    ].some(value => String(value || '').toLowerCase().includes(needle))
  })
})

const webuntisMenus = computed(() => {
  if (role.value === 'teacher') {
    return ['Stundenplan', 'Fehlzeiten', 'Klassen', 'Schüler', 'Unterricht', 'Logs', 'Vergleiche']
  }
  return ['Stundenplan', 'Fehlzeiten', 'Klassen', 'Schüler']
})

function login() {
  const expectedPassword = loginForm.value.role === 'teacher' ? 'lehrer123' : 'schueler123'
  if (!loginForm.value.username.trim()) {
    loginError.value = 'Bitte Benutzername eingeben.'
    return
  }
  if (loginForm.value.password !== expectedPassword) {
    loginError.value = 'Anmeldung fehlgeschlagen. Bitte Zugangsdaten prüfen.'
    return
  }

  role.value = loginForm.value.role
  isAuthenticated.value = true
  loginError.value = ''
  activeMenu.value = 'Heute'
}

function logout() {
  isAuthenticated.value = false
  loginForm.value = { username: '', password: '', role: 'student' }
}

function navigateToSwagger() {
  window.location.href = '/swagger'
}

async function navigateTo(targetMode, row = selectedSyncRow.value || deltaContext.value) {
  if (row) {
    deltaContext.value = {
      pseudo: row.pseudo,
      className: row.className,
      studentName: row.studentName,
      date: row.date,
      period: row.period,
      status: row.status,
      webuntisStatus: row.webuntisStatus,
      scenario: row.scenario,
      targetMode,
    }

    if (row.className && row.className !== 'n/a') {
      seatingClass.value = row.className
    }
    if (row.date) {
      seatingAbsenceDate.value = row.date
    }
  }

  mode.value = targetMode
  if (targetMode === 'webuntis') {
    role.value = 'teacher'
    isAuthenticated.value = true
    activeMenu.value = 'Abwesenheiten'
  }
  if (targetMode === 'moodle') {
    role.value = 'teacher'
    isAuthenticated.value = true
    moodleView.value = 'seating'
    await loadSeating()
  }
}

async function openMoodleView(viewName) {
  moodleView.value = viewName
  if (viewName === 'seating') {
    await loadSeating()
    if (!Object.keys(seating.value).length) seating.value = initialSeatMap()
  }
}

async function openMoodleSeatplanForClass(className) {
  if (className && classes.value.some(item => item.name === className)) {
    seatingClass.value = className
  } else if (!classes.value.some(item => item.name === seatingClass.value) && classes.value.length) {
    seatingClass.value = classes.value[0].name
  }
  await openMoodleView('seating')
}

async function applyDeltaAndReturn() {
  if (deltaContext.value?.targetMode) {
    await triggerSync()
  }
  mode.value = 'sync'
  syncSection.value = 'deltas'
  await loadData()
}

const selectedMoodleAbsence = ref(null)
const selectedUntisAbsence = ref(null)
const moodleForm = ref({
  student_name: '',
  class_name: '',
  date: '2026-11-25',
  reason: '',
  status: STATUS_NACHFRAGEBEDARF,
})

function openMoodleAbsenceModal(absence = null) {
  selectedMoodleAbsence.value = absence

  const className = absence?.class_name || deltaContext.value?.className || seatingClass.value
  if (className) {
    seatingClass.value = className
  }

  moodleForm.value = {
    student_name: absence?.student_name || deltaContext.value?.studentName || '',
    class_name: className || seatingClass.value || '',
    date: absence?.date || deltaContext.value?.date || '2026-11-25',
    reason: absence?.reason || '',
    status: normalizeAbsenceStatus(absence?.status || deltaContext.value?.webuntisStatus),
  }

  moodleOpen.value = true
}

function closeMoodleAbsenceModal() {
  moodleOpen.value = false
  selectedMoodleAbsence.value = null
}

function toggleMoodleAbsenceDetails(absenceId) {
  expandedMoodleAbsenceId.value = expandedMoodleAbsenceId.value === absenceId ? null : absenceId
}

function closeMoodleAbsenceDetails() {
  expandedMoodleAbsenceId.value = null
}

async function saveMoodleAbsence(event) {
  const payload = {
    student_name: moodleForm.value.student_name,
    class_name: moodleForm.value.class_name || seatingClass.value,
    date: moodleForm.value.date,
    reason: moodleForm.value.reason,
    status: normalizeAbsenceStatus(moodleForm.value.status),
  }

  const id = selectedMoodleAbsence.value?.id
  const response = id
    ? await fetch(`${api}/moodle/absences/${id}`, { method: 'PUT', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })
    : await fetch(`${api}/moodle/absences`, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(payload) })

  if (response.ok) {
    closeMoodleAbsenceModal()
    if (await loadData()) {
      notice.value = id ? 'Moodle-Fehlzeit geändert.' : 'Moodle-Fehlzeit erstellt.'
    }
    return
  }

  const payloadError = await response.json().catch(() => ({}))
  notice.value = payloadError?.message || 'Moodle-Fehlzeit konnte nicht gespeichert werden.'
}

async function deleteMoodleAbsence(absence) {
  if (!confirm(`Moodle-Fehlzeit von ${absence.student_name} löschen?`)) return
  const response = await fetch(`${api}/moodle/absences/${absence.id}`, { method: 'DELETE' })
  if (response.ok) {
    await loadData()
    if (expandedMoodleAbsenceId.value === absence.id) {
      expandedMoodleAbsenceId.value = null
    }
    notice.value = 'Moodle-Fehlzeit gelöscht.'
  }
}

async function saveUntisAbsence(event) {
  const payload = Object.fromEntries(new FormData(event.currentTarget))
  payload.status = normalizeAbsenceStatus(payload.status)
  const id = selectedUntisAbsence.value?.id

  const response = id
    ? await fetch(`${api}/absences/${id}`, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })
    : await fetch(`${api}/absences`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload),
    })

  if (response.ok) {
    absenceOpen.value = false
    selectedUntisAbsence.value = null
    await loadData()
    notice.value = id ? 'WebUntis-Fehlzeit geändert.' : 'WebUntis-Fehlzeit erstellt.'
    return
  }

  const payloadError = await response.json().catch(() => ({}))
  notice.value = payloadError?.message || 'WebUntis-Fehlzeit konnte nicht gespeichert werden.'
}

function closeSyncDetails() {
  selectedSyncRow.value = null
  reminderNotice.value = ''
}

const syncDashboardClassFilter = ref('Alle')
const syncDashboardChartData = computed(() => {
  const deviationRows = syncTableRows.value.filter(row => row.scenario !== 'matching')
  const filteredRows = syncDashboardClassFilter.value === 'Alle'
    ? deviationRows
    : deviationRows.filter(row => row.className === syncDashboardClassFilter.value)

  const items = [
    { key: 'webuntis', label: 'Nur WebUntis', count: filteredRows.filter(row => row.scenario === 'webuntis_only').length, cssClass: 'warning' },
    { key: 'moodle', label: 'Nur Moodle', count: filteredRows.filter(row => row.scenario === 'moodle_only').length, cssClass: 'danger' },
    { key: 'status', label: 'Statusabweichung', count: filteredRows.filter(row => row.scenario === 'status_diff').length, cssClass: 'neutral' },
  ]
  const maxCount = Math.max(1, ...items.map(item => item.count))
  return items.map(item => ({ ...item, width: Math.round((item.count / maxCount) * 100) }))
})

const syncDashboardClassNames = computed(() => {
  return [...new Set(syncTableRows.value.map(row => row.className).filter(name => name && name !== 'n/a'))]
    .sort((a, b) => a.localeCompare(b, 'de', { numeric: true }))
})

const syncDashboardHasData = computed(() => {
  return syncDashboardChartData.value.some(item => item.count > 0)
})
</script>

<template>
  <div class="app-shell">
    <main v-if="mode === 'sync'" class="app-shell">
      <div v-if="canAccessSyncHub && !syncAuthenticated" class="flex min-h-screen items-center justify-center p-6">
        <form @submit.prevent="loginSyncHub" class="card w-full max-w-md space-y-4 p-6">
          <div class="sync-login-brand">
            <img :src="appLogoUrl || '/logos/atiw-sync-hub-logo.jpeg'" alt="ATIW Sync Hub" class="sync-login-logo" />
          </div>
          <h1 class="text-center text-slate-900">Sync-Hub Login</h1>
          <p class="text-center text-sm text-muted">Anmeldung mit Admin-Konto erforderlich.</p>

          <button type="button" disabled class="sync-microsoft-login" aria-disabled="true" title="Microsoft-Anmeldung ist nicht verfügbar">
            <span class="sync-microsoft-grid" aria-hidden="true"><i></i><i></i><i></i><i></i></span>
            <span>Mit Microsoft anmelden</span>
          </button>

          <input v-model="syncLoginForm.username" autocomplete="username" placeholder="Admin Benutzername" class="field" />
          <input v-model="syncLoginForm.password" type="password" autocomplete="current-password" placeholder="Passwort" class="field" />
          <p v-if="syncLoginError" class="alert alert-danger">{{ syncLoginError }}</p>
          <button :disabled="syncAuthPending" class="btn btn-primary w-full">{{ syncAuthPending ? 'Prüfe…' : 'Anmelden' }}</button>
        </form>
      </div>

      <div v-else-if="canAccessSyncHub" class="sync-layout">
        <aside :class="['sync-sidebar sync-sidebar-modern relative px-3 py-5 transition-all duration-150', syncDrawerCollapsed ? 'md:w-20' : 'md:w-72', 'w-full md:shrink-0']">
          <button
            @click="syncDrawerCollapsed = !syncDrawerCollapsed"
            class="sync-sidebar-toggle btn btn-secondary absolute -right-3 top-6 hidden h-7 w-7 min-h-0 rounded-full p-0 md:flex"
            :aria-label="syncDrawerCollapsed ? 'Menü aufklappen' : 'Menü einklappen'"
          >
            <img :src="syncDrawerCollapsed ? uiIcons.menu : uiIcons.menuOpen" alt="" class="ui-icon" aria-hidden="true" />
          </button>

          <div :class="['sync-sidebar-brand mb-6', syncDrawerCollapsed ? 'is-collapsed' : '']">
            <img v-if="syncDrawerCollapsed" :src="syncCompactLogoUrl" alt="ASH Logo" class="sync-brand-logo sync-brand-logo-compact" />
            <img v-else-if="appLogoUrl" :src="appLogoUrl" alt="ATIW Logo" class="sync-brand-logo" />
            <div v-else class="sync-brand-fallback">ATIW</div>
            <div v-if="!syncDrawerCollapsed" class="sync-brand-title-wrap">
              <p class="sync-brand-kicker">ATIW Plattform</p>
              <p class="sync-brand-title">Sync Hub</p>
            </div>
          </div>

          <div class="sync-sidebar-nav mt-5 space-y-1">
            <button
              v-for="item in syncNavItems"
              :key="item.key"
              @click="syncSection = item.key"
              :class="['sync-nav-item', syncDrawerCollapsed ? 'justify-center px-0' : '', syncSection === item.key ? 'active' : '']"
              :title="syncDrawerCollapsed ? item.label : ''"
              :aria-label="item.label"
            >
              <span class="sync-nav-item-icon" aria-hidden="true"><img :src="item.icon" alt="" class="ui-icon" /></span>
              <span v-if="!syncDrawerCollapsed">{{ item.label }}</span>
            </button>

            <button
              @click="navigateToSwagger"
              :class="['sync-nav-item', syncDrawerCollapsed ? 'justify-center px-0' : '']"
              :title="syncDrawerCollapsed ? 'Swagger API' : ''"
              aria-label="Swagger API"
            >
              <span class="sync-nav-item-icon" aria-hidden="true"><img :src="uiIcons.settings" alt="" class="ui-icon" /></span>
              <span v-if="!syncDrawerCollapsed">Swagger API</span>
            </button>
          </div>

          <div class="sync-sidebar-footer mt-auto pt-5">
            <button
              @click="logoutSyncHub"
              :class="['sync-nav-item', syncDrawerCollapsed ? 'justify-center px-0' : '']"
              :title="syncDrawerCollapsed ? 'Abmelden' : ''"
              aria-label="Abmelden"
            >
              <span class="sync-nav-item-icon" aria-hidden="true"><img :src="uiIcons.logout" alt="" class="ui-icon" /></span>
              <span v-if="!syncDrawerCollapsed">Abmelden</span>
            </button>
          </div>
        </aside>

        <section class="sync-main sync-main-modern">
          <header class="sync-main-header sync-main-header-modern">
            <div>
              <h1 class="text-xl">{{ syncSection === 'dashboard' ? 'Dashboard' : syncSection === 'deltas' ? 'Deltas' : 'Sync-Logs' }}</h1>
            </div>
            <div class="sync-header-actions flex items-center gap-3">
              <div class="badge badge-success sync-header-badge">Verbunden</div>
              <button @click="triggerSync" :disabled="syncRunPending" class="btn btn-primary sync-header-button" :aria-busy="syncRunPending">
                {{ syncRunPending ? 'Synchronisiert…' : 'Sync jetzt starten' }}
              </button>
            </div>
          </header>

          <div class="page-content sync-page-content">
            <section v-if="syncSection === 'dashboard'" class="sync-hero-grid mb-6">
              <article class="kpi-card sync-hero-card">
                <p class="kpi-title"><img :src="uiIcons.filter" alt="" class="ui-icon" aria-hidden="true" /> Offene Deltas</p>
                <p class="kpi-value">{{ openDeltaCount }}</p>
                <div class="kpi-bar" role="presentation"><span class="kpi-bar-fill warn" :style="{ width: `${syncOpenPercent}%` }"></span></div>
                <p class="text-xs text-muted mt-2">{{ syncOpenPercent }}% offen ({{ openDeltaCount }} von {{ syncTotalCount }})</p>
              </article>
              <article class="kpi-card sync-hero-card">
                <p class="kpi-title"><img :src="uiIcons.checkCircle" alt="" class="ui-icon" aria-hidden="true" /> Synchronisiert</p>
                <p class="kpi-value">{{ syncedCount }}</p>
                <div class="kpi-bar" role="presentation"><span class="kpi-bar-fill ok" :style="{ width: `${syncCoveragePercent}%` }"></span></div>
                <p class="text-xs text-muted mt-2">{{ syncKpiRelationshipText }}</p>
              </article>
              <article class="kpi-card sync-hero-card">
                <p class="kpi-title"><img :src="uiIcons.refresh" alt="" class="ui-icon" aria-hidden="true" /> Letzter Abgleich</p>
                <p class="kpi-value kpi-value-sm">{{ lastSyncLabel }}</p>
                <p class="text-xs text-muted mt-2">Abdeckungsgrad: {{ syncCoveragePercent }}% | Offen: {{ syncOpenPercent }}%</p>
              </article>
            </section>

            <section v-if="syncSection === 'deltas'" class="card sync-panel sync-panel-modern">
              <div class="card-header flex flex-wrap items-center justify-between gap-3">
                <div>
                  <h2>Erkannte Abweichungen</h2>
                  <p class="text-xs text-muted mt-1">Gezielte Navigation in die Zielplattform inklusive Statusvergleich.</p>
                </div>
                <div class="list-toolbar">
                  <div class="field-icon-wrap list-search"><img :src="uiIcons.search" alt="" class="ui-icon text-muted" aria-hidden="true" /><input v-model="syncRowSearch" class="field field-icon" placeholder="Nach Pseudonym, Klasse, Status suchen" /></div>
                  <select v-model="syncSortKey" class="field sort-select" aria-label="Sortierfeld">
                    <option value="className">Klasse</option>
                    <option value="period">Zeitraum</option>
                    <option value="status">Status</option>
                    <option value="targetText">Zielplattform</option>
                    <option value="pseudo">Pseudonym-ID</option>
                  </select>
                  <button
                    @click="syncSortDirection = syncSortDirection === 'asc' ? 'desc' : 'asc'"
                    class="btn btn-secondary btn-icon"
                    :title="syncSortDirection === 'asc' ? 'Aufsteigend sortiert' : 'Absteigend sortiert'"
                    :aria-label="syncSortDirection === 'asc' ? 'Aufsteigend sortiert' : 'Absteigend sortiert'"
                  ><img :src="syncSortDirection === 'asc' ? uiIcons.arrowUp : uiIcons.arrowDown" alt="" class="ui-icon" aria-hidden="true" /></button>
                </div>
              </div>
              <div class="table-shell list-scroll">
                <table class="data-table">
                  <thead><tr><th>Pseudonym-ID</th><th>Klasse</th><th>Zeitraum</th><th>Sync-Status</th><th>Zielplattform</th></tr></thead>
                  <tbody>
                    <tr v-for="row in sortedSyncRows" :key="row.id" @click="openSyncDetails(row)" class="cursor-pointer">
                      <td>{{ row.pseudo }}</td><td>{{ row.className }}</td><td>{{ row.period }}</td>
                      <td><span :class="['badge', row.status === 'Statusabweichung' ? 'badge-warning' : 'badge-accent']">{{ row.status }}</span></td>
                      <td><button @click.stop="navigateTo(row.targetMode, row)" class="btn btn-secondary">{{ row.targetText }}</button></td>
                    </tr>
                    <tr v-if="!sortedSyncRows.length"><td colspan="5" class="py-8 text-center text-sm text-muted">Keine passenden Deltas gefunden.</td></tr>
                  </tbody>
                </table>
              </div>
            </section>

            <section v-if="syncSection === 'logs'" class="mt-6 grid gap-6 lg:grid-cols-2">
              <div class="card"><div class="card-header"><h2>Sync-Logs</h2></div><div class="card-body space-y-2">
                <div v-for="log in logs" :key="log.id" class="border-b border-[var(--border)] py-3 text-sm last:border-0"><p class="font-semibold">{{ log.message }}</p><p class="mt-1 text-xs text-muted">{{ log.created_at }} · {{ log.source }} · {{ log.changes }} Änderungen</p></div>
                <p v-if="!logs.length" class="text-sm text-muted">Keine Logs vorhanden.</p>
              </div></div>
              <div class="card"><div class="card-header"><h2>Änderungen</h2></div><div class="card-body space-y-2">
                <div v-for="change in changes" :key="change.id" class="border-b border-[var(--border)] py-3 text-sm last:border-0"><span class="font-semibold">{{ change.entity_type }}</span> {{ change.entity_id }} – {{ change.change_type }}</div>
                <p v-if="!changes.length" class="text-sm text-muted">Keine Änderungen vorhanden.</p>
              </div></div>
            </section>

            <section v-if="syncSection === 'dashboard'" class="card sync-chart-card mb-6">
              <div class="card-header sync-chart-toolbar">
                <div>
                  <h2>Abweichungen nach Kategorie</h2>
                  <p class="text-xs text-muted mt-1">Diagramm aktualisiert sich dynamisch nach Klassenfilter.</p>
                </div>
                <select v-model="syncDashboardClassFilter" class="field sync-chart-filter" aria-label="Klassenfilter für Abweichungsdiagramm">
                  <option value="Alle">Alle Klassen</option>
                  <option v-for="className in syncDashboardClassNames" :key="className" :value="className">{{ className }}</option>
                </select>
              </div>
              <div class="sync-chart-bars">
                <p v-if="!syncDashboardHasData" class="sync-chart-empty">Für den gewählten Klassenfilter sind aktuell keine Abweichungen vorhanden.</p>
                <div v-for="item in syncDashboardChartData" :key="item.key" class="sync-chart-row">
                  <span class="sync-chart-label">{{ item.label }}</span>
                  <div class="sync-chart-track" role="img" :aria-label="`${item.label}: ${item.count}`">
                    <div :class="['sync-chart-bar', item.cssClass]" :style="{ width: `${item.width}%` }"></div>
                  </div>
                  <span class="sync-chart-count">{{ item.count }}</span>
                </div>
              </div>
            </section>
          </div>
        </section>
      </div>
    </main>

    <div v-if="selectedSyncRow" @click.self="closeSyncDetails" class="modal-backdrop">
      <div class="modal">
        <div class="mb-5 flex items-start justify-between gap-3"><div><h2>Delta-Detail</h2><p class="mt-1 text-xs text-muted">Pseudonym-ID: {{ selectedSyncRow.pseudo }}</p></div><button type="button" @click.stop="closeSyncDetails" class="btn btn-secondary">Schließen</button></div>
        <div class="grid gap-3 rounded-md bg-[var(--surface-muted)] p-4 text-sm md:grid-cols-2"><p><span class="font-semibold">Klasse:</span> {{ selectedSyncRow.className }}</p><p><span class="font-semibold">Zeitraum:</span> {{ selectedSyncRow.period }}</p><p><span class="font-semibold">Student/in:</span> {{ selectedSyncRow.studentName || 'n/a' }}</p><p><span class="font-semibold">Szenario:</span> {{ selectedSyncRow.status }}</p><p><span class="font-semibold">WebUntis Status:</span> {{ selectedSyncRow.webuntisStatus ? statusLabel(selectedSyncRow.webuntisStatus) : 'fehlt' }}</p><p><span class="font-semibold">Moodle Status:</span> {{ selectedSyncRow.moodleStatus ? statusLabel(selectedSyncRow.moodleStatus) : 'fehlt' }}</p></div>
        <div class="alert alert-warning mt-3">{{ syncDeviationSummary(selectedSyncRow) }}</div>
        <div class="mt-5 flex items-center justify-end"><button @click="navigateTo(selectedSyncRow.targetMode)" class="btn btn-primary">Zur Zielplattform</button></div>
        <div class="mt-5 border-t border-[var(--border)] pt-4"><h3>Automatische Erinnerung senden</h3><p class="mt-1 text-xs text-muted">Versendet eine Benachrichtigung zum Nachtragen oder Korrigieren.</p><div class="mt-3 space-y-2"><input v-model="reminderRecipient" placeholder="Empfänger" class="field"/><textarea v-model="reminderMessage" rows="3" class="field"></textarea></div><div class="mt-3 flex items-center justify-between gap-3"><p v-if="reminderNotice" class="text-xs text-muted">{{ reminderNotice }}</p><button @click="sendSyncReminder" :disabled="reminderPending" class="btn btn-primary ml-auto">{{ reminderPending ? 'Sende…' : 'Erinnerung senden' }}</button></div></div>
      </div>
    </div>

    <div v-if="absenceOpen" @click.self="absenceOpen = false; selectedUntisAbsence = null" class="modal-backdrop"><form @submit.prevent="saveUntisAbsence" class="modal space-y-3"><div class="flex items-center justify-between"><h2>{{ selectedUntisAbsence ? 'Fehlzeit bearbeiten' : 'Neue Fehlzeit' }}</h2><button type="button" @click="absenceOpen = false; selectedUntisAbsence = null" class="btn btn-secondary">Schließen</button></div><input name="studentName" :value="selectedUntisAbsence?.studentName || deltaContext?.studentName || ''" required class="field" placeholder="Schülername"/><input name="className" :value="selectedUntisAbsence?.className || deltaContext?.className || seatingClass" required class="field" placeholder="Klasse"/><input name="date" type="date" :value="selectedUntisAbsence?.date || '2026-11-23'" class="field"/><input name="reason" :value="selectedUntisAbsence?.reason || ''" required class="field" placeholder="Grund"/><select name="status" class="field"><option v-for="option in absenceStatusOptions" :key="option.value" :value="option.value" :selected="normalizeAbsenceStatus(selectedUntisAbsence?.status) === option.value">{{ option.label }}</option></select><div class="flex justify-end gap-2"><button type="button" @click="absenceOpen = false; selectedUntisAbsence = null" class="btn btn-secondary">Abbrechen</button><button class="btn btn-primary">Speichern</button></div></form></div>
    <div v-if="moodleOpen" @click.self="closeMoodleAbsenceModal" class="modal-backdrop"><form @submit.prevent="saveMoodleAbsence" class="modal space-y-3"><h2>{{ selectedMoodleAbsence ? 'Moodle-Fehlzeit bearbeiten' : 'Fehlzeit erfassen' }}</h2><select name="class_name" v-model="seatingClass" @change="moodleForm.class_name = seatingClass; moodleForm.student_name = ''" required class="field"><option v-for="schoolClass in classes" :key="schoolClass.id" :value="schoolClass.name">{{ schoolClass.name }}</option></select><select name="student_name" v-model="moodleForm.student_name" required class="field"><option value="">Schüler auswählen</option><option v-for="student in seatingStudents" :key="student.id" :value="student.name">{{ student.name }}</option></select><input name="date" type="date" v-model="moodleForm.date" required class="field"/><input name="reason" v-model="moodleForm.reason" required class="field" placeholder="Grund"/><select name="status" v-model="moodleForm.status" class="field"><option v-for="option in absenceStatusOptions" :key="option.value" :value="option.value">{{ option.label }}</option></select><div class="flex justify-end gap-2"><button type="button" @click="closeMoodleAbsenceModal" class="btn btn-secondary">Abbrechen</button><button class="btn btn-primary">Speichern</button></div></form></div>

    <main v-if="mode === 'moodle'" class="moodle-shell">
      <header class="moodle-topbar">
        <div class="moodle-brand">
          <img v-if="appLogoUrl" :src="appLogoUrl" alt="ATIW Logo" class="moodle-brand-logo" />
          <strong>ATIW Berufskolleg</strong>
        </div>
        <nav class="moodle-nav">
          <button type="button" @click="openMoodleView('start')" :class="moodleView === 'start' ? 'active' : ''">Startseite</button>
          <button type="button" @click="openMoodleView('seating')" :class="moodleView === 'seating' ? 'active' : ''">Dashboard</button>
          <button type="button" @click="openMoodleView('seating')" :class="moodleView === 'seating' ? 'active' : ''">Meine Kurse</button>
        </nav>
        <div class="moodle-top-actions">
          <button class="btn btn-icon" aria-label="Suche"><img :src="uiIcons.search" alt="" class="ui-icon" /></button>
          <button class="btn btn-icon" aria-label="Benachrichtigungen"><img :src="uiIcons.more" alt="" class="ui-icon" /></button>
          <button class="btn btn-icon" aria-label="Einstellungen"><img :src="uiIcons.settings" alt="" class="ui-icon" /></button>
          <div class="moodle-avatar">MD</div>
        </div>
      </header>

      <section v-if="moodleView === 'start'" class="moodle-content">
        <div class="moodle-headline">
          <h1>ATIW-Lernplattform</h1>
          <h2>Hallo, Maximilian Drescher! <span aria-hidden="true">👋</span></h2>
        </div>

        <article class="moodle-message-card">
          <p>Liebe Besucher der ATIW Lernplattform,</p>
          <p>sollten Sie als Gast an einer Online-Sitzung teilnehmen wollen, benötigen Sie ein entsprechendes Passwort.</p>
          <p>Wenden Sie sich hierzu bitte an Ihren jeweiligen Ansprechpartner im ATIW Berufskolleg.</p>
          <p>Mit freundlichen Grüßen<br />Manfred Ziebell</p>
        </article>

        <section class="moodle-course-box">
          <div class="moodle-course-box-head"><h2>Kursbereiche</h2><a href="#">Alles aufklappen</a></div>
          <ul class="moodle-course-list">
            <li v-for="area in moodleCourseAreas" :key="area.label"><button type="button" @click="openMoodleSeatplanForClass()"><img :src="uiIcons.chevronRight" alt="" class="ui-icon" /><span>{{ area.label }} ({{ area.count }})</span></button></li>
          </ul>
        </section>

        <div class="moodle-search-footer">
          <div class="field-icon-wrap moodle-footer-search">
            <input class="field field-icon" placeholder="Kurse suchen" />
            <button type="button" class="moodle-search-btn" aria-label="Suchen"><img :src="uiIcons.search" alt="" class="ui-icon" /></button>
          </div>
        </div>

        <div class="moodle-seating-cta">
          <button type="button" @click="openMoodleSeatplanForClass()" class="btn btn-primary">Zum Sitzplan mit Fehlzeiten</button>
        </div>

        <div v-if="deltaContext" class="moodle-delta-actions">
          <button @click="applyDeltaAndReturn" class="btn btn-primary">Neu abgleichen</button>
          <button @click="mode = 'sync'; syncSection = 'deltas'" class="btn btn-secondary">Zum Sync-Hub</button>
        </div>
      </section>

      <section v-else class="moodle-content moodle-planner-view">
        <div class="moodle-planner-head">
          <div>
            <h1>FS241</h1>
            <p class="text-muted">Direkte Demoansicht: Sitzplan und Fehlzeiten pro Klasse</p>
          </div>
          <div class="flex gap-2">
            <button type="button" @click="openMoodleView('start')" class="btn btn-secondary">Zur Startseite</button>
            <button v-if="isTeacherRole" @click="saveSeating" class="btn btn-primary">Sitzplan speichern</button>
          </div>
        </div>

        <div class="grid gap-5 xl:grid-cols-[220px_minmax(620px,1fr)_320px]">
          <aside class="border border-[var(--border)] bg-white p-4">
            <label class="mb-2 block text-xs font-bold text-muted">Klasse</label>
            <select v-model="seatingClass" class="field"><option v-for="schoolClass in classes" :key="schoolClass.id" :value="schoolClass.name">{{ schoolClass.name }}</option></select>
            <label class="mb-2 mt-3 block text-xs font-bold text-muted">Fehlzeiten-Datum</label>
            <input v-model="seatingAbsenceDate" type="date" class="field" />
            <h2 class="mb-3 mt-5">Schüler ({{ seatingStudents.length }})</h2>
            <div class="max-h-[590px] space-y-1 overflow-y-auto">
              <button
                v-for="student in seatingStudents"
                :key="student.id"
                type="button"
                :draggable="isTeacherRole"
                @dragstart="dragStudent($event, student.id)"
                @click="chooseSeatStudent(student.id)"
                :class="['flex w-full items-center gap-2 border-b border-[var(--border)] py-2 text-left', studentHasAbsence(student.name) ? 'opacity-50' : '', selectedSeatStudentId === student.id ? 'bg-[var(--accent-soft)]' : '']"
              >
                <div class="flex h-8 w-8 items-center justify-center bg-[var(--accent-soft)] text-xs font-bold text-[var(--accent)]">{{ student.name.split(' ').map(n => n[0]).join('') }}</div>
                <div><p class="text-sm font-semibold">{{ student.name }}</p><p class="text-xs text-muted">{{ student.className }}</p></div>
              </button>
            </div>
          </aside>

          <section class="border border-[var(--border)] bg-white p-5">
            <h2 class="mb-4">Sitzplan {{ seatingClass }}</h2>
            <div class="mb-3 border border-[var(--border)] bg-[var(--surface-muted)] py-2 text-center text-xs text-muted">TAFEL</div>
            <div class="grid grid-cols-4 gap-2">
              <button v-for="seatNumber in 20" :key="seatNumber" type="button" @click="placeSelectedStudent(seatNumber)" @dragover.prevent @drop="dropStudent($event, seatNumber)" :class="['flex min-h-24 w-full items-center justify-center border p-2 text-left', seating[`seat-${seatNumber}`] ? 'border-[var(--accent)] bg-[var(--accent-soft)]' : 'border-[var(--border)] bg-[var(--surface-muted)]']">
                <template v-if="studentById(seating[`seat-${seatNumber}`])">
                  <div class="text-center"><div class="mx-auto flex h-10 w-10 items-center justify-center bg-[var(--accent-soft)] text-xs font-bold text-[var(--accent)]">{{ studentById(seating[`seat-${seatNumber}`]).name.split(' ').map(n => n[0]).join('') }}</div><p class="mt-2 text-xs font-semibold">{{ studentById(seating[`seat-${seatNumber}`]).name }}</p><span v-if="studentHasAbsence(studentById(seating[`seat-${seatNumber}`]).name)" class="badge badge-danger mt-1">Fehlt</span></div>
                </template>
                <span v-else class="text-xs text-muted">{{ seatNumber }}</span>
              </button>
            </div>
          </section>

          <aside class="border border-[var(--border)] bg-white p-4">
            <div class="mb-3 flex items-center justify-between">
              <h2>Fehlzeiten</h2>
              <button
                v-if="isTeacherRole"
                @click="openMoodleAbsenceModal()"
                class="btn btn-primary btn-icon"
                title="Fehlzeit eintragen"
                aria-label="Fehlzeit eintragen"
              >+</button>
            </div>
            <div class="mb-3 list-toolbar">
              <div class="field-icon-wrap list-search"><img :src="uiIcons.search" alt="" class="ui-icon text-muted" aria-hidden="true" /><input v-model="moodleAbsenceSearch" class="field field-icon" placeholder="Fehlzeiten suchen" /></div>
              <button
                @click="moodleAbsenceListOpen = !moodleAbsenceListOpen"
                class="btn btn-secondary btn-icon"
                :title="moodleAbsenceListOpen ? 'Liste einklappen' : 'Liste ausklappen'"
                :aria-label="moodleAbsenceListOpen ? 'Liste einklappen' : 'Liste ausklappen'"
              ><img :src="moodleAbsenceListOpen ? uiIcons.arrowDown : uiIcons.chevronRight" alt="" class="ui-icon" aria-hidden="true" /></button>
            </div>
            <div v-if="moodleAbsenceListOpen" class="list-scroll">
              <div v-for="absence in filteredMoodleAbsences" :key="absence.id" class="moodle-absence-item">
                <button
                  type="button"
                  class="moodle-absence-row"
                  @click="toggleMoodleAbsenceDetails(absence.id)"
                  :aria-expanded="expandedMoodleAbsenceId === absence.id"
                >
                  <div>
                    <p class="text-sm font-semibold">{{ absence.student_name }}</p>
                    <p class="mt-1 text-xs text-muted">{{ absence.class_name }}</p>
                  </div>
                  <span class="text-muted"><img :src="expandedMoodleAbsenceId === absence.id ? uiIcons.arrowDown : uiIcons.chevronRight" alt="" class="ui-icon" aria-hidden="true" /></span>
                </button>

                <div v-if="expandedMoodleAbsenceId === absence.id" class="moodle-absence-details">
                  <p class="text-xs text-muted">{{ absence.date }} · {{ absence.reason }}</p>
                  <span :class="['badge mt-2', statusBadgeClass(absence.status)]">{{ statusLabel(absence.status) }}</span>

                  <div v-if="isTeacherRole" class="mt-3 flex gap-2">
                    <button
                      @click="openMoodleAbsenceModal(absence)"
                      class="btn btn-secondary btn-icon"
                      title="Bearbeiten"
                      aria-label="Bearbeiten"
                    ><img :src="uiIcons.settings" alt="" class="ui-icon" aria-hidden="true" /></button>
                    <button
                      @click="deleteMoodleAbsence(absence)"
                      class="btn btn-danger btn-icon"
                      title="Löschen"
                      aria-label="Löschen"
                    ><img :src="uiIcons.delete" alt="" class="ui-icon" aria-hidden="true" /></button>
                    <button
                      @click="closeMoodleAbsenceDetails"
                      class="btn btn-secondary btn-icon"
                      title="Schließen"
                      aria-label="Schließen"
                    ><img :src="uiIcons.close" alt="" class="ui-icon" aria-hidden="true" /></button>
                  </div>
                </div>
              </div>
              <p v-if="!filteredMoodleAbsences.length" class="text-sm text-muted">Keine passenden Fehlzeiten.</p>
            </div>
            <p v-else class="text-sm text-muted">Liste eingeklappt.</p>
          </aside>
        </div>

        <div v-if="deltaContext" class="moodle-delta-actions">
          <button @click="applyDeltaAndReturn" class="btn btn-primary">Neu abgleichen</button>
          <button @click="mode = 'sync'; syncSection = 'deltas'" class="btn btn-secondary">Zum Sync-Hub</button>
        </div>
      </section>
    </main>

    <main v-if="mode === 'webuntis'" class="min-h-screen bg-white">
      <template v-if="!isAuthenticated">
        <div class="grid min-h-screen grid-cols-[64px_1fr] bg-white">
          <aside class="border-r border-[var(--border)] bg-[var(--surface-muted)] py-4">
            <div class="mx-auto flex h-10 w-10 items-center justify-center border border-[var(--border)] bg-[var(--accent)] text-lg font-bold text-white">un</div>
            <div class="mt-8 border-l-2 border-[var(--accent)] bg-[var(--accent-soft)] py-3 text-center"><span class="inline-block h-4 w-4 border-2 border-[var(--accent)]"></span></div>
          </aside>

          <div class="grid min-h-screen grid-cols-1 lg:grid-cols-[1fr_430px]">
            <section class="px-10 py-14 lg:px-16">
              <p class="text-sm text-muted">Heute {{ new Intl.DateTimeFormat('de-DE').format(new Date()) }}</p>
              <h1 class="mt-12 text-xl">ATIW gGmbH Paderborn</h1>
              <button type="button" class="mt-3 border-b border-transparent text-sm text-muted hover:border-[var(--text-muted)]">Schule wechseln</button>
            </section>

            <section class="flex min-h-[620px] items-center justify-center border-l border-[var(--border)] px-8 py-12">
              <form @submit.prevent="login" class="w-full max-w-[300px]">
                <div class="mb-8 flex justify-center"><div class="simple-login-logo" aria-label="ATIW Logo">ATIW</div></div>
                <h1 class="mb-5 text-center text-xl font-normal text-muted">Login</h1>

                <button type="button" class="mb-8 flex w-full items-center justify-center gap-3 rounded-full border border-[var(--border)] px-4 py-2.5 text-sm text-[var(--text)]"><span class="inline-flex h-5 w-5 items-center justify-center bg-[var(--accent)] text-xs font-bold text-white">O</span>Office 365 Anmeldung</button>

                <div class="mb-7 flex items-center gap-3 text-xs text-muted"><span class="h-px flex-1 bg-[var(--border)]"></span>oder<span class="h-px flex-1 bg-[var(--border)]"></span></div>

                <label class="mb-1 block text-xs font-semibold text-[var(--accent)]">Rolle</label>
                <select v-model="loginForm.role" class="field mb-3"><option value="student">Schüleransicht</option><option value="teacher">Lehreransicht</option></select>

                <label class="mb-1 block text-xs font-semibold text-[var(--accent)]">Benutzername</label>
                <div class="flex border-b border-[var(--border)]"><input v-model="loginForm.username" autocomplete="username" class="min-w-0 flex-1 border-0 bg-transparent py-2 text-sm outline-none"/><span class="px-2 py-2 text-[var(--accent)]" aria-hidden="true">⌖</span></div>

                <label class="mb-1 mt-5 block text-xs font-semibold text-[var(--accent)]">Passwort</label>
                <input v-model="loginForm.password" type="password" autocomplete="current-password" class="field" placeholder="Passwort" />

                <p v-if="loginError" class="alert alert-danger mt-3">{{ loginError }}</p>
                <button :disabled="loginForm.password === ''" class="mt-5 w-full border border-[var(--border)] bg-[var(--surface-muted)] px-4 py-2.5 text-sm text-muted disabled:opacity-70">Login</button>
                <button type="button" class="mt-4 w-full text-xs text-[var(--text)] underline">Passwort vergessen?</button>

                <div class="mt-12 flex items-center justify-center gap-3 text-xs text-muted"><button type="button" class="border border-[var(--border)] px-3 py-1.5">Impressum</button><button type="button" class="border border-[var(--border)] px-3 py-1.5">Datenschutzerklärung</button></div>
              </form>
            </section>
          </div>
        </div>
      </template>
      <template v-else>
        <div class="webuntis-shell">
          <aside class="webuntis-sidebar">
            <div class="webuntis-brand"><div class="webuntis-un">un</div><div><p class="school">ATIW gGmbH<br />Paderborn</p><p class="term">2026/2027</p></div></div>
            <nav>
              <button
                v-for="item in webuntisSidebarItems"
                :key="item.key"
                @click="activeMenu = item.key"
                :class="['webuntis-nav-item', activeMenu === item.key ? 'active' : '']"
              >
                <img :src="item.icon" alt="" class="ui-icon" aria-hidden="true" />
                <span>{{ item.label }}</span>
              </button>
            </nav>
            <div class="webuntis-profile"><div class="avatar">MD</div><div><p>maximilian.drescher</p><small>Schüler*in</small></div><button @click="logout" class="webuntis-logout"><img :src="uiIcons.logout" alt="" class="ui-icon" />Abmelden</button></div>
          </aside>

          <main class="webuntis-main">
            <div v-if="deltaContext" class="mb-4 flex gap-2"><button @click="applyDeltaAndReturn" class="btn btn-primary">Neu abgleichen</button><button @click="mode = 'sync'; syncSection = 'deltas'" class="btn btn-secondary">Zum Sync-Hub</button></div>
            <h1 class="webuntis-title">Heute {{ new Intl.DateTimeFormat('de-DE').format(new Date()) }}</h1>

            <section class="webuntis-card"><p><strong>Letzte Anmeldung:</strong> Donnerstag, 26.11.2026 11:17:50</p><p><strong>Letzte Planaktualisierung aus Untis:</strong> {{ logs[0]?.created_at || 'Dienstag, 08.12.2026 07:57:00' }}</p></section>
            <section class="webuntis-card news"><h2>Nachrichten</h2><p>Keine Tagesnachrichten</p></section>

            <section v-if="activeMenu === 'Abwesenheiten'" class="webuntis-card mt-5">
              <div class="mb-3 list-toolbar">
                <div class="field-icon-wrap list-search"><img :src="uiIcons.search" alt="" class="ui-icon text-muted" aria-hidden="true" /><input v-model="untisAbsenceSearch" class="field field-icon" placeholder="Abwesenheiten suchen" /></div>
                <button v-if="role === 'teacher'" @click="selectedUntisAbsence = null; absenceOpen = true" class="btn btn-primary">Fehlzeit</button>
              </div>
              <div class="table-shell list-scroll">
                <table class="data-table">
                  <thead><tr><th>Datum</th><th>Abwesenheitsgrund</th><th>Status</th><th v-if="role === 'teacher'">Aktion</th></tr></thead>
                  <tbody>
                    <tr v-for="absence in untisAbsences" :key="absence.id">
                      <td>{{ absence.date }}</td>
                      <td><p class="font-semibold">{{ absence.reason }}</p><p class="text-xs text-muted">{{ absence.studentName }} · {{ absence.className }}</p></td>
                      <td><span :class="['badge', statusBadgeClass(absence.status)]">{{ statusLabel(absence.status) }}</span></td>
                      <td v-if="role === 'teacher'"><div class="flex gap-1"><button @click="selectedUntisAbsence = absence; absenceOpen = true" class="btn btn-secondary">Bearbeiten</button><button @click="deleteAbsence(absence)" class="btn btn-danger">Löschen</button></div></td>
                    </tr>
                  </tbody>
                </table>
                <p v-if="!untisAbsences.length" class="py-6 text-center text-sm text-muted">Keine Abwesenheiten.</p>
              </div>
            </section>
          </main>
        </div>
      </template>
    </main>
  </div>
</template>
