# ADR 0003: One installation per vendor

- Status: accepted
- Date: 2026-12-11

## Context
The platform "goes to a vendor". Each vendor has its own Viva account, domain, branding and
data-protection responsibility.

## Decision
No multi-tenancy. Each vendor gets its own installation; all installations run the same
released code and update from GitHub Releases.

## Consequences
Simpler code and isolation of data and payments. Operating many installations needs the
self-updater and a simple way to see versions (each `/health` reports its version).
