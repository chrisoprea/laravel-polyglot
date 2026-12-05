package main

import (
	"slices"
	"strings"
)

// PHPFree tells whether an operation can run without PHP.
type PHPFree struct {
	Operation string   `json:"operation"`
	Stage     string   `json:"stage"`
	Ready     bool     `json:"ready"`
	Blockers  []string `json:"blockers"`
	Notes     []string `json:"notes"`
}

// CheckPHPFree checks every operation whose id starts with the prefix.
func CheckPHPFree(inventory *Inventory, prefix string) []PHPFree {
	var results []PHPFree

	for _, id := range inventory.IDs() {
		if prefix != "" && id != prefix && !strings.HasPrefix(id, strings.TrimSuffix(prefix, ".")+".") {
			continue
		}

		results = append(results, checkOperation(id, inventory.Operations[id]))
	}

	return results
}

func checkOperation(id string, operation Operation) PHPFree {
	result := PHPFree{Operation: id, Stage: operation.Stage, Blockers: []string{}, Notes: []string{}}
	route := operation.Route

	if !slices.ContainsFunc(operation.Implementations, func(name string) bool { return name != local }) {
		result.Blockers = append(result.Blockers, "no native implementation")
	}

	if route.Use == local {
		result.Blockers = append(result.Blockers, "routed to php")
	}

	if route.Fallback != nil && *route.Fallback == local {
		result.Blockers = append(result.Blockers, "falls back to php")
	}

	if route.Canary != nil && route.Canary.Use == local {
		result.Blockers = append(result.Blockers, "canary runs on php")
	}

	if route.Shadow != nil && route.Shadow.Use == local {
		result.Blockers = append(result.Blockers, "shadowed by php")
	}

	if route.Canary != nil && route.Use == local && route.Canary.Percentage < 100 {
		result.Notes = append(result.Notes, "promote the canary to 100% first")
	}

	result.Ready = len(result.Blockers) == 0

	if result.Ready && operation.PHPHandler != nil {
		result.Notes = append(result.Notes, "the php handler "+*operation.PHPHandler+" can be removed")
	}

	return result
}
