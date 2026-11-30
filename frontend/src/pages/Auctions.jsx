import { useEffect, useState } from 'react'
import { api } from '../api'
import { peso, Notice, Badge, errText } from '../ui'

export default function Auctions({ user }) {
  const isAdmin = user.role === 'admin' // Rule 9: only the Admin approves auctions

  const [auctions, setAuctions] = useState([])
  const [matured, setMatured] = useState([])
  const [form, setForm] = useState({ loan_id: '', starting_price: '', auction_date: '' })
  const [notice, setNotice] = useState(null)

  async function load() {
    try {
      setAuctions(await api('auctions.php'))
      setMatured(await api('loans.php?status=matured'))
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) })
    }
  }

  useEffect(() => {
    load()
  }, [])

  async function run(call, okText) {
    try {
      await call()
      setNotice({ type: 'ok', text: okText })
      await load()
      return true
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) })
      return false
    }
  }

  async function schedule(e) {
    e.preventDefault()
    const body = { loan_id: Number(form.loan_id), starting_price: Number(form.starting_price) }
    if (form.auction_date) body.auction_date = form.auction_date
    const ok = await run(() => api('auctions.php', { method: 'POST', body }), 'Auction scheduled')
    if (ok) setForm({ loan_id: '', starting_price: '', auction_date: '' })
  }

  function markSold(id) {
    const price = window.prompt('Sold price?')
    if (!price) return
    const buyer = window.prompt('Buyer name?')
    if (!buyer) return
    run(
      () => api(`auctions.php?id=${id}`, { method: 'PUT', body: { result: 'sold', sold_price: Number(price), buyer_name: buyer } }),
      'Auction recorded as sold'
    )
  }

  const markUnsold = (id) =>
    run(() => api(`auctions.php?id=${id}`, { method: 'PUT', body: { result: 'unsold' } }), 'Auction recorded as unsold')

  return (
    <section>
      <h2>Auctions</h2>
      <Notice notice={notice} onClose={() => setNotice(null)} />

      {isAdmin ? (
        <form className="card row" onSubmit={schedule}>
          <h3>Schedule an auction</h3>
          <select value={form.loan_id} onChange={(e) => setForm({ ...form, loan_id: e.target.value })} required>
            <option value="">Choose a matured loan...</option>
            {matured.map((l) => (
              <option key={l.id} value={l.id}>
                Loan #{l.id} (item #{l.item_id}, balance {peso(l.figures.balance)})
              </option>
            ))}
          </select>
          <input
            type="number"
            min="0"
            step="0.01"
            placeholder="Starting price"
            value={form.starting_price}
            onChange={(e) => setForm({ ...form, starting_price: e.target.value })}
            required
          />
          <input type="date" value={form.auction_date} onChange={(e) => setForm({ ...form, auction_date: e.target.value })} />
          <button className="primary">Schedule</button>
        </form>
      ) : (
        <div className="notice warn">Only the Admin can schedule auctions. You can view them here.</div>
      )}

      <div className="scroll">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Loan</th>
              <th>Item</th>
              <th>Date</th>
              <th>Starting</th>
              <th>Sold for</th>
              <th>Buyer</th>
              <th>Status</th>
              {isAdmin && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>
            {auctions.map((a) => (
              <tr key={a.id}>
                <td>{a.id}</td>
                <td>#{a.loan_id}</td>
                <td>#{a.item_id}</td>
                <td>{a.auction_date}</td>
                <td>{peso(a.starting_price)}</td>
                <td>{a.sold_price ? peso(a.sold_price) : '-'}</td>
                <td>{a.buyer_name || '-'}</td>
                <td>
                  <Badge status={a.status} />
                </td>
                {isAdmin && (
                  <td className="actions">
                    {a.status === 'scheduled' && (
                      <>
                        <button onClick={() => markSold(a.id)}>Sold</button>
                        <button onClick={() => markUnsold(a.id)}>Unsold</button>
                      </>
                    )}
                  </td>
                )}
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  )
}
