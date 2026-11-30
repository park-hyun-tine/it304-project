// api.js - one place that talks to the PHP API.
// credentials: 'include' sends the login cookie, so the PHP session works.

export const BASE = 'http://localhost/sanglalog-pawnshop-loan-ledger/api'

export async function api(path, { method = 'GET', body } = {}) {
  let res
  try {
    res = await fetch(`${BASE}/${path}`, {
      method,
      credentials: 'include',
      headers: body ? { 'Content-Type': 'application/json' } : undefined,
      body: body ? JSON.stringify(body) : undefined,
    })
  } catch {
    throw new Error('Cannot reach the API. Is Apache running in XAMPP?')
  }

  let data = null
  try {
    data = await res.json()
  } catch {
    /* empty or non-JSON reply */
  }

  if (!res.ok) {
    const err = new Error(data?.error || `Request failed (${res.status})`)
    err.status = res.status
    throw err
  }
  return data
}
