import { useEffect, useState } from 'react'
import { api } from './api'
import Login from './pages/Login'
import Loans from './pages/Loans'
import Items from './pages/Items'
import Customers from './pages/Customers'
import Auctions from './pages/Auctions'

// Small line icons (inline SVG, so they take the text color and need no library).
const ICONS = {
  loans: (
    <>
      <rect x="2" y="6" width="20" height="12" rx="2" />
      <circle cx="12" cy="12" r="2.5" />
      <path d="M6 12h.01M18 12h.01" />
    </>
  ),
  items: (
    <>
      <path d="M21 8l-9-5-9 5 9 5 9-5z" />
      <path d="M3 8v8l9 5 9-5V8" />
      <path d="M12 13v8" />
    </>
  ),
  customers: (
    <>
      <circle cx="9" cy="8" r="3.5" />
      <path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6" />
      <path d="M16 4.5a3.5 3.5 0 010 7" />
      <path d="M18 14.2c2.2.6 3.5 2.5 3.5 5.8" />
    </>
  ),
  auctions: (
    <>
      <path d="M14 13l-8.5 8.5a2.1 2.1 0 01-3-3L11 10" />
      <path d="M16 16l6-6" />
      <path d="M8 8l6-6" />
      <path d="M9 7l8 8" />
      <path d="M21 11l-8-8" />
    </>
  ),
  logout: (
    <>
      <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" />
      <path d="M16 17l5-5-5-5" />
      <path d="M21 12H9" />
    </>
  ),
}

function Icon({ name }) {
  return (
    <svg
      className="icon"
      viewBox="0 0 24 24"
      width="18"
      height="18"
      fill="none"
      stroke="currentColor"
      strokeWidth="1.8"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      {ICONS[name]}
    </svg>
  )
}

export default function App() {
  const [user, setUser] = useState(null)
  const [checking, setChecking] = useState(true)
  const [tab, setTab] = useState('loans')

  // On page load, ask the API if the login cookie is still valid.
  useEffect(() => {
    api('login.php')
      .then((r) => setUser(r.user))
      .catch(() => setUser(null))
      .finally(() => setChecking(false))
  }, [])

  async function logout() {
    await api('login.php', { method: 'DELETE' }).catch(() => {})
    setUser(null)
    setTab('loans')
  }

  if (checking) return <p className="center muted">Loading...</p>
  if (!user) return <Login onLogin={setUser} />

  const staff = user.role !== 'customer'
  const tabs = staff
    ? [
        ['loans', 'Loans'],
        ['items', 'Items'],
        ['customers', 'Customers'],
        ['auctions', 'Auctions'],
      ]
    : [['loans', 'My Loans']]

  return (
    <div className="app">
      <header className="top">
        <div className="brand">
          Sanglalog <span>Pawnshop Loan Ledger</span>
        </div>
        <nav>
          {tabs.map(([key, label]) => (
            <button key={key} className={tab === key ? 'tab active' : 'tab'} onClick={() => setTab(key)}>
              <Icon name={key} />
              <span>{label}</span>
            </button>
          ))}
        </nav>
        <div className="who">
          {user.name} <em>({user.role})</em>
          <button className="ghost with-icon" onClick={logout}>
            <Icon name="logout" />
            <span>Log out</span>
          </button>
        </div>
      </header>

      {/* key={tab} restarts the fade-in animation every time you navigate */}
      <main key={tab} className="page">
        {tab === 'loans' && <Loans user={user} />}
        {tab === 'items' && staff && <Items />}
        {tab === 'customers' && staff && <Customers />}
        {tab === 'auctions' && staff && <Auctions user={user} />}
      </main>
    </div>
  )
}
