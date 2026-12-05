# Builds lib.rs from sorted "<proto.package> <path.rs>" lines. The modules must
# nest like the packages, since prost refers to other packages through super::.
{
  n = split($1, parts, ".")
  common = 0
  while (common < depth && common < n && stack[common + 1] == parts[common + 1]) common++
  for (i = depth; i > common; i--) printf "%s}\n", indent(i - 1)
  for (i = common + 1; i <= n; i++) { printf "%spub mod %s {\n", indent(i - 1), parts[i]; stack[i] = parts[i] }
  depth = n
  printf "%sinclude!(\"%s\");\n", indent(n), $2
}
END { for (i = depth; i > 0; i--) printf "%s}\n", indent(i - 1) }
function indent(k,   s, j) { s = ""; for (j = 0; j < k; j++) s = s "    "; return s }
