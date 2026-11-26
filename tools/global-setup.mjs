// Cria os produtos de teste antes dos testes (a loja real começa vazia: o catálogo é do cliente).
import { execFileSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';

export const root = fileURLToPath(new URL('..', import.meta.url));

export function fixtures(action) {
  if (process.env.CDF_URL) {
    return; // contra outro ambiente não se mexe em dados.
  }
  execFileSync(`${root}bin/wp`, ['cdf', 'fixtures', action], { cwd: root, stdio: 'inherit' });
}

export default async function globalSetup() {
  fixtures('create');
}
