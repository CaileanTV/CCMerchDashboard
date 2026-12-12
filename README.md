# Merch Dashboard

WordPress plugin for creator and merchandise management: admin tooling in WordPress Admin and a secure, standalone dashboard for content creators.

**Status:** Foundation phase. See [docs/PROJECT-STATUS.md](docs/PROJECT-STATUS.md).

## Quick start

Requirements: PHP ≥ 8.2, Node 24, npm ≥ 11, Composer 2 (global or `.tools/composer.phar`).

```bash
npm ci
node bin/composer.mjs install
npm run lint        # ESLint + PHPCS + PHPStan
npm test            # PHPUnit
npm run wp:start    # local WordPress + WooCommerce at http://127.0.0.1:9400 (admin / password)
```

## Documentation

All project documentation lives in [docs/](docs/README.md) (in Danish). AI agents must follow [docs/AI-DEVELOPMENT.md](docs/AI-DEVELOPMENT.md).

## Prodigi scene list

The Prodigi scenes and the SKUs with mockups come only from the owner's survey in `prodigi-mockups/` (ADR-138). When Prodigi adds variants, the owner runs `node opdater.js --alle` and `node liste.js` in `prodigi-mockups/`, then `node bin/prodigi-scenes.mjs <produkter-scener.json> <varianter-scener.json> [variants.json]` here, and commits the new `src/Modules/ProductDesigner/Providers/prodigi-scenes.json`.

Fixed rules (step 79.8): nothing goes to the live site before the owner approves the concrete proposal; customers and creators never see the name "Prodigi" (text, images, file names, metadata; wp-admin may show it); no accounts, terms or orders; API keys are entered only by the owner.

## License

GPL-2.0-or-later
