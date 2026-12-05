package main

import (
	"bufio"
	"io/fs"
	"os"
	"path/filepath"
	"regexp"
	"strings"
)

// BridgeFree tells whether native code can keep running once the bridge is removed.
type BridgeFree struct {
	Source   string    `json:"source"`
	Ready    bool      `json:"ready"`
	Findings []Finding `json:"findings"`
}

// Finding is a line of native code that depends on the bridge.
type Finding struct {
	File     string `json:"file"`
	Line     int    `json:"line"`
	Blocking bool   `json:"blocking"`
	Message  string `json:"message"`
}

type rule struct {
	pattern  *regexp.Regexp
	blocking bool
	message  string
}

var rules = map[string][]rule{
	".go": {
		{regexp.MustCompile(`"polyglot/(?:packages|bridge)[/"]`), true, "imports bridge code instead of the generated contracts"},
		{regexp.MustCompile(`"github\.com/[^"]*/(?:php|phpserialize)[^"]*"`), true, "imports a PHP serialization library"},
	},
	".rs": {
		{regexp.MustCompile(`\bpolyglot_(?:bridge|packages)\b`), true, "uses bridge code instead of the generated contracts"},
		{regexp.MustCompile(`\bphp_serde\b|\bserde_php\b`), true, "uses a PHP serialization library"},
	},
	"*": {
		{regexp.MustCompile(`O:\d+:"[A-Za-z\\]+"`), true, "reads or writes serialized PHP objects"},
		{regexp.MustCompile(`/polyglot/completions`), false, "reports completions to the bridge; point it at the new consumer before removing the bridge"},
	},
}

var skipped = map[string]bool{"target": true, "vendor": true, "node_modules": true, ".git": true}

// CheckBridgeFree scans the native sources under a directory.
func CheckBridgeFree(source string) (BridgeFree, error) {
	result := BridgeFree{Source: source, Findings: []Finding{}}

	err := filepath.WalkDir(source, func(path string, entry fs.DirEntry, err error) error {
		if err != nil {
			return err
		}

		if entry.IsDir() {
			if skipped[entry.Name()] {
				return filepath.SkipDir
			}

			return nil
		}

		extension := filepath.Ext(path)
		if _, ok := rules[extension]; !ok {
			return nil
		}

		findings, err := scan(path, append(rules[extension], rules["*"]...))
		if err != nil {
			return err
		}

		result.Findings = append(result.Findings, findings...)

		return nil
	})

	result.Ready = true
	for _, finding := range result.Findings {
		if finding.Blocking {
			result.Ready = false
		}
	}

	return result, err
}

func scan(path string, rules []rule) ([]Finding, error) {
	file, err := os.Open(path)
	if err != nil {
		return nil, err
	}
	defer file.Close()

	var findings []Finding

	scanner := bufio.NewScanner(file)
	for number := 1; scanner.Scan(); number++ {
		line := scanner.Text()

		if comment := strings.TrimSpace(line); strings.HasPrefix(comment, "//") {
			continue
		}

		for _, rule := range rules {
			if rule.pattern.MatchString(line) {
				findings = append(findings, Finding{File: filepath.ToSlash(path), Line: number, Blocking: rule.blocking, Message: rule.message})
			}
		}
	}

	return findings, scanner.Err()
}
