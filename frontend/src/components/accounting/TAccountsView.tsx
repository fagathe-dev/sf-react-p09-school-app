import { useReferentielStore } from '@/stores/referentiel.store';
import { formatCents, toTAccounts } from './amounts';
import type { BordereauSheet } from './types';

/** Projection en lecture seule des écritures saisies en comptes en T (grand livre), pour contrôler les soldes. */
export const TAccountsView = ({ sheet }: { sheet: BordereauSheet }) => {
  const pcgByCode = useReferentielStore((s) => s.pcgByCode);
  const accounts = toTAccounts(sheet, (code) => pcgByCode[code]?.label);

  if (accounts.length === 0) {
    return <p className="text-small text-muted mb-0">Les comptes en T apparaissent dès qu'une ligne a un compte et un montant.</p>;
  }

  return (
    <div className="t-accounts" aria-label="Comptes en T">
      {accounts.map((account) => (
        <div key={account.account} className="t-account" data-testid="t-account">
          <div className="t-account-title">
            <strong className="text-mono">{account.account}</strong>
            <span className="text-xs text-muted d-block">{account.label || '—'}</span>
          </div>
          <div className="t-account-sides">
            {[account.debits, account.credits].map((movements, side) => (
              <div key={side} aria-label={side === 0 ? 'Débit' : 'Crédit'}>
                {movements.map((m, i) => (
                  <div key={i} className="t-account-movement">
                    <span>{m.ref}</span>
                    <span className="text-mono">{formatCents(m.cents, false)}</span>
                  </div>
                ))}
              </div>
            ))}
          </div>
          <div className="t-account-footer">
            {account.balance === 0 ? 'Compte soldé' : `Solde ${account.balance > 0 ? 'débiteur' : 'créditeur'} : ${formatCents(Math.abs(account.balance))}`}
          </div>
        </div>
      ))}
    </div>
  );
};
