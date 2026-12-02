import { useEffect, useState } from 'react'
import { api } from '../api'
import { peso, Notice, Badge, errText } from '../ui'

const STATUSES = ['', 'active', 'matured', 'paid', 'renewed', 'auctioned']

export default function Loans({ user }) {
  const staff = user.role !== 'customer'
  const isAdmin = user.role === 'admin'

  const [allLoans, setAllLoans] = useState([])
  const [items, setItems] = useState([])
  const [customers, setCustomers] = useState([])
  const [filter, setFilter] = useState('')
  const [notice, setNotice] = useState(null)
  const [payFor, setPayFor] = useState(null)
  const [amount, setAmount] = useState('')
  const [form, setForm] = useState({ item_id: '', principal: '', interest_rate: '', customer_id: '' })

  async function load() {
    try {
      const [loansRes, itemsRes, customersRes] = await Promise.all([
        api('loans.php'),
        staff ? api('items.php?status=pawned') : Promise.resolve([]),
        isAdmin ? api('customers.php') : Promise.resolve([]),
      ]);
      setAllLoans(loansRes);
      if (staff) setItems(Array.isArray(itemsRes) ? itemsRes : []);
      if (isAdmin) setCustomers(Array.isArray(customersRes) ? customersRes : []);
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) });
    }
  }

  useEffect(() => {
    load();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const loans = filter ? allLoans.filter((l) => l.status === filter) : allLoans;

  // Only show pawned items that do not already have an active/matured loan
  const freeItems = items.filter(
    (i) => i.status === 'pawned' &&
         !allLoans.some((l) => l.item_id === i.id && (l.status === 'active' || l.status === 'matured'))
  );

  async function run(call, okText) {
    try {
      await call();
      setNotice({ type: 'ok', text: okText });
      await load();
      return true;
    } catch (e) {
      setNotice({ type: 'error', text: errText(e) });
      return false;
    }
  }

  async function pay(id) {
    const ok = await run(
      () => api('payments.php', { method: 'POST', body: { loan_id: id, amount: Number(amount) } }),
      'Payment recorded'
    );
    if (ok) {
      setPayFor(null);
      setAmount('');
    }
  }

  const redeem = (id) => run(() => api(`loans.php?id=${id}&action=redeem`, { method: 'PUT' }), 'Item redeemed. Loan is paid.');
  const renew = (id) => run(() => api(`loans.php?id=${id}&action=renew`, { method: 'PUT' }), 'Loan renewed for 30 days.');
  const deleteLoan = (id) => run(() => api(`loans.php?id=${id}`, { method: 'DELETE' }), 'Loan deleted');

  async function createLoan(e) {
    e.preventDefault();
    const body = { item_id: Number(form.item_id), principal: Number(form.principal) };
    if (isAdmin && form.customer_id) body.customer_id = Number(form.customer_id);
    if (isAdmin && form.interest_rate) body.interest_rate = Number(form.interest_rate);
    const ok = await run(() => api('loans.php', { method: 'POST', body }), 'Loan created');
    if (ok) setForm({ item_id: '', principal: '', interest_rate: '', customer_id: '' });
  }

  const matured = allLoans.filter((l) => l.status === 'matured').length;
  const openLoans = allLoans.filter((l) => l.status === 'active' || l.status === 'matured');
  const outstanding = openLoans.reduce((sum, l) => sum + l.figures.balance, 0);
  const closed = allLoans.filter((l) => ['paid', 'renewed', 'auctioned'].includes(l.status)).length;
  const stats = [
    ['Active loans', allLoans.filter((l) => l.status === 'active').length, 'active'],
    ['Matured', matured, 'matured'],
    ['Outstanding balance', peso(outstanding), 'balance'],
    ['Closed loans', closed, 'paid'],
  ];

  return (
    <section>
      <h2>{staff ? 'Loans' : 'My Loans'}</h2>

      <div className="stats">
        {stats.map(([label, value, kind]) => (
          <div key={label} className={`stat ${kind}`}>
            <span className="stat-label">{label}</span>
            <span className="stat-value">{value}</span>
          </div>
        ))}
      </div>
      <Notice notice={notice} onClose={() => setNotice(null)} />

      {matured > 0 && staff && (
        <div className="notice warn">
          {matured} loan{matured > 1 ? 's are' : ' is'} past maturity and ready for auction.
        </div>
      )}

      {staff && (
        <form className="card row" onSubmit={createLoan}>
          <h3>New loan</h3>
          {isAdmin && (
            <>
              <label>Customer</label>
              <select
                value={form.customer_id}
                onChange={(e) => setForm({ ...form, customer_id: e.target.value })}
                required
              >
                <option value="">Choose a customer...</option>
                {customers.map((c) => (
                  <option key={c.id} value={c.id}>
                    {c.full_name} ({c.valid_id_number || c.contact_number || 'no ID'})
                  </option>
                ))}
              </select>
            </>
          )}
          <select value={form.item_id} onChange={(e) => setForm({ ...form, item_id: e.target.value })} required>
            <option value="">Choose a pawned item ({freeItems.length} available)...</option>
            {freeItems.map((i) => (
              <option key={i.id} value={i.id}>
                #{i.id} {i.description} (appraised {peso(i.appraised_value)})
              </option>
            ))}
          </select>
          <input
            type="number"
            min="0"
            step="0.01"
            placeholder="Principal"
            value={form.principal}
            onChange={(e) => setForm({ ...form, principal: e.target.value })}
            required
          />
          {isAdmin && (
            <input
              type="number"
              min="0"
              step="0.01"
              placeholder="Rate % / month (default 3)"
              value={form.interest_rate}
              onChange={(e) => setForm({ ...form, interest_rate: e.target.value })}
            />
          )}
          <button className="primary">Create loan</button>
        </form>
      )}

      <div className="bar">
        <label>
          Status{' '}
          <select value={filter} onChange={(e) => setFilter(e.target.value)}>
            {STATUSES.map((s) => (
              <option key={s} value={s}>
                {s || 'all'}
              </option>
            ))}
          </select>
        </label>
        <button className="ghost" onClick={load}>
          Refresh
        </button>
      </div>

      <div className="scroll">
        <table>
          <thead>
            <tr>
              <th>#</th>
              <th>Item</th>
              {isAdmin && <th>Customer</th>}
              <th>Principal</th>
              <th>Rate</th>
              <th>Due</th>
              <th>Maturity</th>
              <th>Status</th>
              <th>Interest due</th>
              <th>Balance</th>
              {staff && <th>Actions</th>}
            </tr>
          </thead>
          <tbody>
            {loans.map((l) => {
              const f = l.figures
              const open = l.status === 'active' || l.status === 'matured'
              return (
                <tr key={l.id} className={l.status === 'matured' ? 'row-matured' : ''}>
                  <td>{l.id}</td>
                  <td>#{l.item_id}</td>
                  {isAdmin && (
                    <td>{l.customer_name || l.customer_id || '-'}</td>
                  )}
                  <td>{peso(l.principal)}</td>
                  <td>{Number(l.interest_rate)}%</td>
                  <td>{l.due_date}</td>
                  <td>
                    {l.maturity_date}
                    {open && f.days_to_maturity !== null && (
                      <div className="muted small">
                        {f.days_to_maturity < 0 ? `${-f.days_to_maturity} days past` : `${f.days_to_maturity} days left`}
                      </div>
                    )}
                  </td>
                  <td>
                    <Badge status={l.status} />
                  </td>
                  <td>{open ? peso(f.interest_due) : '-'}</td>
                  <td>
                    <strong>{open ? peso(f.balance) : '-'}</strong>
                  </td>
                  {staff && (
                    <td className="actions">
                      {open && payFor !== l.id && (
                        <>
                          <button onClick={() => setPayFor(l.id)}>Pay</button>
                          <button onClick={() => redeem(l.id)}>Redeem</button>
                          {l.status === 'active' && <button onClick={() => renew(l.id)}>Renew</button>}
                          <button className="danger" onClick={() => deleteLoan(l.id)}>Delete</button>
                        </>
                      )}
                      {payFor === l.id && (
                        <span className="inline">
                          <input
                            type="number"
                            min="0"
                            step="0.01"
                            placeholder="Amount"
                            value={amount}
                            onChange={(e) => setAmount(e.target.value)}
                            autoFocus
                          />
                          <button className="primary" onClick={() => pay(l.id)}>
                            Save
                          </button>
                          <button className="ghost" onClick={() => setPayFor(null)}>
                            Cancel
                          </button>
                        </span>
                      )}
                    </td>
                  )}
                </tr>
              )
            })}
            {loans.length === 0 && (
              <tr>
                <td colSpan={staff ? 10 : 9} className="muted center">
                  No loans to show.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </section>
  );
}