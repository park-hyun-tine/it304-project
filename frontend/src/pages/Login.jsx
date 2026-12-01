import { useState, useEffect } from 'react'
import { api } from '../api'
import { Notice, PasswordInput, errText } from '../ui'

const INITIAL_DEMO = [
  ['Admin', 'admin@sanglalog.test'],
  ['Staff', 'staff@sanglalog.test'],
  ['Customer (Maria)', 'maria@sanglalog.test'],
  ['Customer (Pedro)', 'pedro@sanglalog.test'],
]

const EMPTY = {
  full_name: '',
  email: '',
  password: '',
  confirm: '',
  contact_number: '',
  address: '',
  valid_id_number: '',
}

export default function Login({ onLogin }) {
  const [mode, setMode] = useState('login')
  const [email, setEmail] = useState('staff@sanglalog.test')
  const [password, setPassword] = useState('password')
  const [reg, setReg] = useState(EMPTY)
  const [notice, setNotice] = useState(null)
  const [busy, setBusy] = useState(false)
  const [demoAccounts, setDemoAccounts] = useState(() => {
    const saved = localStorage.getItem('demoAccounts')
    return saved ? JSON.parse(saved) : INITIAL_DEMO
  })

  useEffect(() => {
    localStorage.setItem('demoAccounts', JSON.stringify(demoAccounts))
  }, [demoAccounts])

  function switchMode(next) {
    setMode(next)
    setNotice(null)
  }

  async function submitLogin(e) {
    e.preventDefault()
    setBusy(true)
    setNotice(null)
    try {
      const r = await api('login.php', { method: 'POST', body: { email, password } })
      onLogin(r.user)
    } catch (err) {
      setNotice({ type: 'error', text: errText(err) })
    } finally {
      setBusy(false)
    }
  }

  async function submitRegister(e) {
    e.preventDefault()
    if (reg.password !== reg.confirm) {
      setNotice({ type: 'error', text: 'Passwords do not match' })
      return
    }
    setBusy(true)
    setNotice(null)
    try {
      const res = await fetch('http://localhost/sanglalog-pawnshop-loan-ledger/api/register.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'include',
        body: JSON.stringify({
          full_name: reg.full_name,
          email: reg.email,
          password: reg.password,
          contact_number: reg.contact_number,
          address: reg.address,
          valid_id_number: reg.valid_id_number,
        }),
      })
      if (!res.ok) {
        const err = await res.json().catch(() => ({}))
        throw new Error(err.error || err.message || `HTTP ${res.status}`)
      }
      await res.json()

      // Save new customer to demo list BEFORE navigating away
      setDemoAccounts(prev => [...prev, [`Customer (${reg.full_name})`, reg.email]])

      // Account created: log straight in as the new customer
      const r = await api('login.php', { method: 'POST', body: { email: reg.email, password: reg.password } })
      onLogin(r.user)
    } catch (err) {
      setNotice({ type: 'error', text: errText(err) })
    } finally {
      setBusy(false)
    }
  }

  const field = (key, label, type = 'text', placeholder = '') => (
    <>
      <label>{label}</label>
      <input
        type={type}
        value={reg[key]}
        placeholder={placeholder}
        onChange={(e) => setReg({ ...reg, [key]: e.target.value })}
        required
      />
    </>
  )

  return (
    <div className="login-wrap">
      {mode === 'login' ? (
        <form className="card login" onSubmit={submitLogin}>
          <h1>Sanglalog</h1>
          <p className="muted">Pawnshop Loan Ledger</p>
          <Notice notice={notice} onClose={() => setNotice(null)} />

          <label>Email</label>
          <input value={email} onChange={(e) => setEmail(e.target.value)} type="email" required />

          <label>Password</label>
          <PasswordInput value={password} onChange={(e) => setPassword(e.target.value)} />

          <button className="primary" disabled={busy}>
            {busy ? 'Logging in...' : 'Log in'}
          </button>

          <p className="switch">
            New customer?{' '}
            <button type="button" className="link" onClick={() => switchMode('register')}>
              Create new account
            </button>
          </p>

          <div className="demo">
            <span className="muted">Demo accounts (password: password)</span>
            <div>
              {demoAccounts.map(([label, mail]) => (
                <button type="button" key={mail} className="chip" onClick={() => setEmail(mail)}>
                  {label}
                </button>
              ))}
            </div>
          </div>
        </form>
      ) : (
        <form className="card login" onSubmit={submitRegister}>
          <h1>Create account</h1>
          <p className="muted">For customers of the pawnshop</p>
          <Notice notice={notice} onClose={() => setNotice(null)} />

          {field('full_name', 'Full name')}
          {field('email', 'Email', 'email')}

          <label>Password (at least 8 characters)</label>
          <PasswordInput
            value={reg.password}
            onChange={(e) => setReg({ ...reg, password: e.target.value })}
            autoComplete="new-password"
          />

          <label>Confirm password</label>
          <PasswordInput
            value={reg.confirm}
            onChange={(e) => setReg({ ...reg, confirm: e.target.value })}
            autoComplete="new-password"
          />

          {field('contact_number', 'Contact number')}
          {field('address', 'Address')}
          {field('valid_id_number', 'Valid ID number')}

          <p className="muted small">
            If the shop already has you on record, use the same ID and contact number and your existing loans will
            appear after you log in.
          </p>

          <button className="primary" disabled={busy}>
            {busy ? 'Creating...' : 'Create account'}
          </button>

          <p className="switch">
            Already have an account?{' '}
            <button type="button" className="link" onClick={() => switchMode('login')}>
              Log in
            </button>
          </p>
        </form>
      )}
    </div>
  )
}