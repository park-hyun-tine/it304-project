import { useEffect, useState } from 'react'
import { api } from '../api'
import { peso, Notice, Badge, errText } from '../ui'

const CATEGORIES = ['jewelry', 'gadget', 'appliance', 'other']
const EMPTY = { customer_id: '', description: '', category: 'jewelry', appraised_value: '' }

export default function Items() {
  const [items, setItems] = useState([])
  const [customers, setCustomers] = useState([])
  const [form, setForm] = useState(EMPTY)
  const [notice, setNotice] = useState(null)

  async function load() {
    try {
      setItems(await api('items.php'))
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
      await api('items.php', {
        method: 'POST',
        body: { ...form, customer_id: Number(form.customer_id), appraised_value: Number(form.appraised_value) },
      })
      setNotice({ type: 'ok', text: 'Item recorded' })
      setForm(EMPTY)
      await load()
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) })
    }
  }

  const nameOf = (id) => customers.find((c) => c.id === id)?.full_name ?? `#${id}`

  return (
    <section>
      <h2>Pawned items</h2>
      <Notice notice={notice} onClose={() => setNotice(null)} />

      <form className="card row" onSubmit={save}>
        <h3>Record an item</h3>
        <select value={form.customer_id} onChange={(e) => setForm({ ...form, customer_id: e.target.value })} required>
          <option value="">Choose a customer...</option>
          {customers.map((c) => (
            <option key={c.id} value={c.id}>
              {c.full_name}
            </option>
          ))}
        </select>
        <input
          placeholder="Description"
          value={form.description}
          onChange={(e) => setForm({ ...form, description: e.target.value })}
          required
        />
        <select value={form.category} onChange={(e) => setForm({ ...form, category: e.target.value })}>
          {CATEGORIES.map((c) => (
            <option key={c}>{c}</option>
          ))}
        </select>
        <input
          type="number"
          min="0"
          step="0.01"
          placeholder="Appraised value"
          value={form.appraised_value}
          onChange={(e) => setForm({ ...form, appraised_value: e.target.value })}
          required
        />
        <button className="primary">Save item</button>
      </form>

      <div className="scroll">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Customer</th>
              <th>Description</th>
              <th>Category</th>
              <th>Appraised</th>
              <th>Status</th>
            </tr>
          </thead>
          <tbody>
            {items.map((i) => (
              <tr key={i.id}>
                <td>{i.id}</td>
                <td>{nameOf(i.customer_id)}</td>
                <td>{i.description}</td>
                <td>{i.category}</td>
                <td>{peso(i.appraised_value)}</td>
                <td>
                  <Badge status={i.status} />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  )
}
