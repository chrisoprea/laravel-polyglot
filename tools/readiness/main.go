// Command readiness reports which operations can run without PHP and which
// native code can keep running without the bridge.
//
//	readiness -inventory polyglot.inventory.yaml -source examples/go-identity [-domain identity] [-format markdown|json] [-strict]
package main

import (
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"os"
	"strings"
)

// Report is the readiness of a code base.
type Report struct {
	PHPFree    []PHPFree    `json:"php_free"`
	BridgeFree []BridgeFree `json:"bridge_free"`
}

type sources []string

func (s *sources) String() string     { return strings.Join(*s, ",") }
func (s *sources) Set(v string) error { *s = append(*s, v); return nil }

func main() {
	var dirs sources

	inventory := flag.String("inventory", "polyglot.inventory.yaml", "the inventory written by polyglot:inventory")
	domain := flag.String("domain", "", "only check operations under this domain, service or operation")
	format := flag.String("format", "markdown", "the report format: markdown or json")
	strict := flag.Bool("strict", false, "exit with an error when native code still depends on the bridge")
	flag.Var(&dirs, "source", "a directory of native code to scan (repeatable)")
	flag.Parse()

	report, err := build(*inventory, *domain, dirs)
	if err != nil {
		fmt.Fprintln(os.Stderr, "readiness:", err)
		os.Exit(2)
	}

	if err := write(os.Stdout, report, *format); err != nil {
		fmt.Fprintln(os.Stderr, "readiness:", err)
		os.Exit(2)
	}

	if *strict && !report.bridgeFree() {
		os.Exit(1)
	}
}

func build(path, domain string, dirs []string) (Report, error) {
	inventory, err := LoadInventory(path)
	if err != nil {
		return Report{}, err
	}

	report := Report{PHPFree: CheckPHPFree(inventory, domain), BridgeFree: []BridgeFree{}}

	for _, dir := range dirs {
		result, err := CheckBridgeFree(dir)
		if err != nil {
			return Report{}, err
		}

		report.BridgeFree = append(report.BridgeFree, result)
	}

	return report, nil
}

func (r Report) bridgeFree() bool {
	for _, result := range r.BridgeFree {
		if !result.Ready {
			return false
		}
	}

	return true
}

func write(w io.Writer, report Report, format string) error {
	switch format {
	case "json":
		encoder := json.NewEncoder(w)
		encoder.SetIndent("", "  ")

		return encoder.Encode(report)
	case "markdown":
		_, err := io.WriteString(w, markdown(report))

		return err
	default:
		return fmt.Errorf("unknown format %q", format)
	}
}

func markdown(report Report) string {
	var b strings.Builder

	b.WriteString("# Migration readiness\n\n## PHP-free operations\n\n")
	b.WriteString("| Operation | Stage | Ready | Blockers | Notes |\n|---|---|---|---|---|\n")

	for _, result := range report.PHPFree {
		fmt.Fprintf(&b, "| `%s` | %s | %s | %s | %s |\n",
			result.Operation, result.Stage, yesNo(result.Ready), list(result.Blockers), list(result.Notes))
	}

	b.WriteString("\n## Bridge-free native code\n\n")

	if len(report.BridgeFree) == 0 {
		b.WriteString("No sources scanned.\n")

		return b.String()
	}

	b.WriteString("| Source | Ready | Findings |\n|---|---|---|\n")

	for _, result := range report.BridgeFree {
		findings := make([]string, 0, len(result.Findings))
		for _, finding := range result.Findings {
			findings = append(findings, fmt.Sprintf("`%s:%d` %s", finding.File, finding.Line, finding.Message))
		}

		fmt.Fprintf(&b, "| `%s` | %s | %s |\n", result.Source, yesNo(result.Ready), list(findings))
	}

	return b.String()
}

func yesNo(ready bool) string {
	if ready {
		return "yes"
	}

	return "no"
}

func list(items []string) string {
	if len(items) == 0 {
		return "-"
	}

	return strings.Join(items, "<br>")
}
