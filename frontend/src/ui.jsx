import { useState } from 'react'

// ui.jsx - small shared pieces used by every page.

export const peso = (n) =>
  n === null || n === undefined
    ? '-'
    : '₱' +
      Number(n).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      })

// Shows the PHP API's message, e.g. "409 Payment is more than the outstanding balance".
export function Notice({ notice, onClose }) {
  if (!notice) return null
  return (
    <div className={`notice ${notice.type}`} onClick={onClose} title="Click to close">
      {notice.text}
    </div>
  )
}

export function Badge({ status }) {
  return <span className={`badge ${status}`}>{status}</span>
}

// Turns an API error into the text shown to the user.
export const errText = (e) => (e.status ? `${e.status}: ${e.message}` : e.message)

// Password box with an eye button to show or hide what you typed.
export function PasswordInput({ value, onChange, placeholder, autoComplete = 'current-password' }) {
  const [shown, setShown] = useState(false)
  return (
    <div className="pw">
      <input
        type={shown ? 'text' : 'password'}
        value={value}
        onChange={onChange}
        placeholder={placeholder}
        autoComplete={autoComplete}
        required
      />
      <button
        type="button"
        className="eye"
        onClick={() => setShown(!shown)}
        aria-label={shown ? 'Hide password' : 'Show password'}
        title={shown ? 'Hide password' : 'Show password'}
      >
        <svg
          viewBox="0 0 24 24"
          width="20"
          height="20"
          fill="none"
          stroke="currentColor"
          strokeWidth="1.8"
          strokeLinecap="round"
          strokeLinejoin="round"
          aria-hidden="true"
        >
          {shown ? (
            <>
              <path d="M17.9 17.9A10.9 10.9 0 0112 19c-6.4 0-10-7-10-7a18.5 18.5 0 015.1-5.9" />
              <path d="M9.9 5.1A10.4 10.4 0 0112 5c6.4 0 10 7 10 7a18.6 18.6 0 01-2.2 3.2" />
              <path d="M14.1 14.1a3 3 0 01-4.2-4.2" />
              <path d="M1 1l22 22" />
            </>
          ) : (
            <>
              <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" />
              <circle cx="12" cy="12" r="3" />
            </>
          )}
        </svg>
      </button>
    </div>
  )
}
