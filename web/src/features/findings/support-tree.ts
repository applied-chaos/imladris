import type { SupportNode } from "./api";

/** True when this branch of the chain ends in Evidence on every counted path. */
export function endsInEvidence(node: SupportNode): boolean {
  if (node.end === "evidence") return true;
  if (node.end) return false;
  const counted = node.children.filter((c) => c.counted);
  return counted.length > 0 && counted.every(endsInEvidence);
}

export function findNode(node: SupportNode, code: string): SupportNode | undefined {
  if (node.code === code) return node;
  for (const child of node.children) {
    const found = findNode(child, code);
    if (found) return found;
  }
  return undefined;
}

export function citesNoEvidence(root: SupportNode, code: string): boolean {
  const walk = (node: SupportNode): boolean =>
    (node.code === code && node.end === "no_evidence") || node.children.some(walk);
  return walk(root);
}

/** How many of the root's chains end in Evidence, out of every chain (proposed ones too). */
export function chainSummary(root: SupportNode): { ok: number; total: number; counted: number } {
  return {
    ok: root.children.filter(endsInEvidence).length,
    total: root.children.length,
    counted: root.children.filter((c) => c.counted).length,
  };
}
