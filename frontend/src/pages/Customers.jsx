import { useEffect, useState } from 'react'
import { api } from '../api'
import { Notice, errText } from '../ui'

const EMPTY = { full_name: '', contact_number: '', address: '', valid_id_number: '' }

export default function Customers() {
  const [customers, setCustomers] = useState([])
  const [form, setForm] = useState(EMPTY)
  const [notice, setNotice] = useState(null)

  async function load() {
    try {
      setCustomers(await api('customers.php'))
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) })
    }
  }

  useEffect(() => {
    load()
  }, [])

  async function save(e) {
    e.preventDefault()
    try {
      await api('customers.php', { method: 'POST', body: form })
      setNotice({ type: 'ok', text: 'Customer registered' })
      setForm(EMPTY)
      await load()
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) })
    }
  }

  const field = (key, placeholder) => (
    <input placeholder={placeholder} value={form[key]} onChange={(e) => setForm({ ...form, [key]: e.target.value })} required />
  )

  return (
    <section>
      <h2>Customers</h2>
      <Notice notice={notice} onClose={() => setNotice(null)} />

      <form className="card row" onSubmit={save}>
        <h3>Register a customer</h3>
        {field('full_name', 'Full name')}
        {field('contact_number', 'Contact number')}
        {field('address', 'Address')}
        {field('valid_id_number', 'Valid ID number')}
        <button className="primary">Save customer</button>
      </form>

      <div className="scroll">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Name</th>
              <th>Contact</th>
              <th>Address</th>
              <th>Valid ID</th>
            </tr>
          </thead>
          <tbody>
            {customers.map((c) => (
              <tr key={c.id}>
                <td>{c.id}</td>
                <td>{c.full_name}</td>
                <td>{c.contact_number}</td>
                <td>{c.address}</td>
                <td>{c.valid_id_number}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  )
}
