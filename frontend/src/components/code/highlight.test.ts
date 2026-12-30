import { describe, expect, it } from 'vitest';
import { tokenizeLine } from './highlight';

describe('tokenizeLine', () => {
  it('repère mots-clés, chaînes et nombres SQL', () => {
    expect(tokenizeLine("SELECT country FROM orders WHERE status = 'paid' LIMIT 10;", 'sql')).toEqual([
      { kind: 'kw', text: 'SELECT' },
      { kind: 'txt', text: ' country ' },
      { kind: 'kw', text: 'FROM' },
      { kind: 'txt', text: ' orders ' },
      { kind: 'kw', text: 'WHERE' },
      { kind: 'txt', text: ' status = ' },
      { kind: 'str', text: "'paid'" },
      { kind: 'txt', text: ' ' },
      { kind: 'kw', text: 'LIMIT' },
      { kind: 'txt', text: ' ' },
      { kind: 'num', text: '10' },
      { kind: 'txt', text: ';' },
    ]);
  });

  it('traite l’apostrophe VBA comme un commentaire', () => {
    expect(tokenizeLine("Dim x ' compteur", 'vba')).toEqual([
      { kind: 'kw', text: 'Dim' },
      { kind: 'txt', text: ' x ' },
      { kind: 'com', text: "' compteur" },
    ]);
  });

  it('gère les fichiers de configuration Data Engineer (YAML, Terraform)', () => {
    expect(tokenizeLine('materialized: true # vue', 'yaml')).toEqual([
      { kind: 'txt', text: 'materialized: ' },
      { kind: 'kw', text: 'true' },
      { kind: 'txt', text: ' ' },
      { kind: 'com', text: '# vue' },
    ]);
    expect(tokenizeLine('resource "aws_s3_bucket" "raw" {', 'hcl')[0]).toEqual({ kind: 'kw', text: 'resource' });
  });

  it('laisse un langage inconnu en texte brut', () => {
    expect(tokenizeLine('du texte 42', '')).toEqual([
      { kind: 'txt', text: 'du texte ' },
      { kind: 'num', text: '42' },
    ]);
  });
});
