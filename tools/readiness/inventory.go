package main

import (
	"fmt"
	"os"
	"sort"

	"gopkg.in/yaml.v3"
)

const local = "php"

// Inventory is the file written by "php artisan polyglot:inventory".
type Inventory struct {
	Operations map[string]Operation `yaml:"operations"`
}

// Operation is one operation of the inventory.
type Operation struct {
	Mode            string   `yaml:"mode"`
	Implementations []string `yaml:"implementations"`
	PHPHandler      *string  `yaml:"php_handler"`
	Route           Route    `yaml:"route"`
	Stage           string   `yaml:"stage"`
}

// Route is the routing rule of an operation.
type Route struct {
	Use      string  `yaml:"use"`
	Fallback *string `yaml:"fallback"`
	Canary   *Target `yaml:"canary"`
	Shadow   *Target `yaml:"shadow"`
}

// Target is the implementation a canary or a shadow sends calls to.
type Target struct {
	Use        string  `yaml:"use"`
	Percentage float64 `yaml:"percentage"`
}

// LoadInventory reads an inventory file.
func LoadInventory(path string) (*Inventory, error) {
	raw, err := os.ReadFile(path)
	if err != nil {
		return nil, err
	}

	var inventory Inventory
	if err := yaml.Unmarshal(raw, &inventory); err != nil {
		return nil, fmt.Errorf("parse %s: %w", path, err)
	}

	return &inventory, nil
}

// IDs returns the operation ids in order.
func (i *Inventory) IDs() []string {
	ids := make([]string, 0, len(i.Operations))
	for id := range i.Operations {
		ids = append(ids, id)
	}
	sort.Strings(ids)

	return ids
}
