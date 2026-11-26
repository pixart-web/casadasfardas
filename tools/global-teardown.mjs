// Apaga os produtos de teste no fim (CDF_KEEP_FIXTURES=1 para os manter e inspecionar).
import { fixtures } from './global-setup.mjs';

export default async function globalTeardown() {
  if (!process.env.CDF_KEEP_FIXTURES) {
    fixtures('delete');
  }
}
