// @generated
impl serde::Serialize for CompareRule {
    #[allow(deprecated)]
    fn serialize<S>(&self, serializer: S) -> std::result::Result<S::Ok, S::Error>
    where
        S: serde::Serializer,
    {
        use serde::ser::SerializeStruct;
        let mut len = 0;
        if !self.path.is_empty() {
            len += 1;
        }
        if self.rule.is_some() {
            len += 1;
        }
        let mut struct_ser = serializer.serialize_struct("polyglot.options.v1.CompareRule", len)?;
        if !self.path.is_empty() {
            struct_ser.serialize_field("path", &self.path)?;
        }
        if let Some(v) = self.rule.as_ref() {
            match v {
                compare_rule::Rule::Ignore(v) => {
                    struct_ser.serialize_field("ignore", v)?;
                }
                compare_rule::Rule::Unordered(v) => {
                    struct_ser.serialize_field("unordered", v)?;
                }
                compare_rule::Rule::Tolerance(v) => {
                    struct_ser.serialize_field("tolerance", v)?;
                }
            }
        }
        struct_ser.end()
    }
}
impl<'de> serde::Deserialize<'de> for CompareRule {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "path",
            "ignore",
            "unordered",
            "tolerance",
        ];

        #[allow(clippy::enum_variant_names)]
        enum GeneratedField {
            Path,
            Ignore,
            Unordered,
            Tolerance,
        }
        impl<'de> serde::Deserialize<'de> for GeneratedField {
            fn deserialize<D>(deserializer: D) -> std::result::Result<GeneratedField, D::Error>
            where
                D: serde::Deserializer<'de>,
            {
                struct GeneratedVisitor;

                impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
                    type Value = GeneratedField;

                    fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                        write!(formatter, "expected one of: {:?}", &FIELDS)
                    }

                    #[allow(unused_variables)]
                    fn visit_str<E>(self, value: &str) -> std::result::Result<GeneratedField, E>
                    where
                        E: serde::de::Error,
                    {
                        match value {
                            "path" => Ok(GeneratedField::Path),
                            "ignore" => Ok(GeneratedField::Ignore),
                            "unordered" => Ok(GeneratedField::Unordered),
                            "tolerance" => Ok(GeneratedField::Tolerance),
                            _ => Err(serde::de::Error::unknown_field(value, FIELDS)),
                        }
                    }
                }
                deserializer.deserialize_identifier(GeneratedVisitor)
            }
        }
        struct GeneratedVisitor;
        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = CompareRule;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                formatter.write_str("struct polyglot.options.v1.CompareRule")
            }

            fn visit_map<V>(self, mut map_: V) -> std::result::Result<CompareRule, V::Error>
                where
                    V: serde::de::MapAccess<'de>,
            {
                let mut path__ = None;
                let mut rule__ = None;
                while let Some(k) = map_.next_key()? {
                    match k {
                        GeneratedField::Path => {
                            if path__.is_some() {
                                return Err(serde::de::Error::duplicate_field("path"));
                            }
                            path__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Ignore => {
                            if rule__.is_some() {
                                return Err(serde::de::Error::duplicate_field("ignore"));
                            }
                            rule__ = map_.next_value::<::std::option::Option<_>>()?.map(compare_rule::Rule::Ignore);
                        }
                        GeneratedField::Unordered => {
                            if rule__.is_some() {
                                return Err(serde::de::Error::duplicate_field("unordered"));
                            }
                            rule__ = map_.next_value::<::std::option::Option<_>>()?.map(compare_rule::Rule::Unordered);
                        }
                        GeneratedField::Tolerance => {
                            if rule__.is_some() {
                                return Err(serde::de::Error::duplicate_field("tolerance"));
                            }
                            rule__ = map_.next_value::<::std::option::Option<::pbjson::private::NumberDeserialize<_>>>()?.map(|x| compare_rule::Rule::Tolerance(x.0));
                        }
                    }
                }
                Ok(CompareRule {
                    path: path__.unwrap_or_default(),
                    rule: rule__,
                })
            }
        }
        deserializer.deserialize_struct("polyglot.options.v1.CompareRule", FIELDS, GeneratedVisitor)
    }
}
impl serde::Serialize for ExecutionMode {
    #[allow(deprecated)]
    fn serialize<S>(&self, serializer: S) -> std::result::Result<S::Ok, S::Error>
    where
        S: serde::Serializer,
    {
        let variant = match self {
            Self::Unspecified => "EXECUTION_MODE_UNSPECIFIED",
            Self::Sync => "EXECUTION_MODE_SYNC",
            Self::Async => "EXECUTION_MODE_ASYNC",
        };
        serializer.serialize_str(variant)
    }
}
impl<'de> serde::Deserialize<'de> for ExecutionMode {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "EXECUTION_MODE_UNSPECIFIED",
            "EXECUTION_MODE_SYNC",
            "EXECUTION_MODE_ASYNC",
        ];

        struct GeneratedVisitor;

        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = ExecutionMode;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                write!(formatter, "expected one of: {:?}", &FIELDS)
            }

            fn visit_i64<E>(self, v: i64) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                i32::try_from(v)
                    .ok()
                    .and_then(|x| x.try_into().ok())
                    .ok_or_else(|| {
                        serde::de::Error::invalid_value(serde::de::Unexpected::Signed(v), &self)
                    })
            }

            fn visit_u64<E>(self, v: u64) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                i32::try_from(v)
                    .ok()
                    .and_then(|x| x.try_into().ok())
                    .ok_or_else(|| {
                        serde::de::Error::invalid_value(serde::de::Unexpected::Unsigned(v), &self)
                    })
            }

            fn visit_str<E>(self, value: &str) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                match value {
                    "EXECUTION_MODE_UNSPECIFIED" => Ok(ExecutionMode::Unspecified),
                    "EXECUTION_MODE_SYNC" => Ok(ExecutionMode::Sync),
                    "EXECUTION_MODE_ASYNC" => Ok(ExecutionMode::Async),
                    _ => Err(serde::de::Error::unknown_variant(value, FIELDS)),
                }
            }
        }
        deserializer.deserialize_any(GeneratedVisitor)
    }
}
impl serde::Serialize for OperationOptions {
    #[allow(deprecated)]
    fn serialize<S>(&self, serializer: S) -> std::result::Result<S::Ok, S::Error>
    where
        S: serde::Serializer,
    {
        use serde::ser::SerializeStruct;
        let mut len = 0;
        if !self.id.is_empty() {
            len += 1;
        }
        if self.mode != 0 {
            len += 1;
        }
        if self.side_effects != 0 {
            len += 1;
        }
        if self.shadow_safe {
            len += 1;
        }
        if self.default_timeout_ms != 0 {
            len += 1;
        }
        if self.requires_idempotency_key {
            len += 1;
        }
        if !self.required_scopes.is_empty() {
            len += 1;
        }
        if self.max_request_bytes != 0 {
            len += 1;
        }
        if !self.compare.is_empty() {
            len += 1;
        }
        let mut struct_ser = serializer.serialize_struct("polyglot.options.v1.OperationOptions", len)?;
        if !self.id.is_empty() {
            struct_ser.serialize_field("id", &self.id)?;
        }
        if self.mode != 0 {
            let v = ExecutionMode::try_from(self.mode)
                .map_err(|_| serde::ser::Error::custom(format!("Invalid variant {}", self.mode)))?;
            struct_ser.serialize_field("mode", &v)?;
        }
        if self.side_effects != 0 {
            let v = SideEffects::try_from(self.side_effects)
                .map_err(|_| serde::ser::Error::custom(format!("Invalid variant {}", self.side_effects)))?;
            struct_ser.serialize_field("sideEffects", &v)?;
        }
        if self.shadow_safe {
            struct_ser.serialize_field("shadowSafe", &self.shadow_safe)?;
        }
        if self.default_timeout_ms != 0 {
            struct_ser.serialize_field("defaultTimeoutMs", &self.default_timeout_ms)?;
        }
        if self.requires_idempotency_key {
            struct_ser.serialize_field("requiresIdempotencyKey", &self.requires_idempotency_key)?;
        }
        if !self.required_scopes.is_empty() {
            struct_ser.serialize_field("requiredScopes", &self.required_scopes)?;
        }
        if self.max_request_bytes != 0 {
            struct_ser.serialize_field("maxRequestBytes", &self.max_request_bytes)?;
        }
        if !self.compare.is_empty() {
            struct_ser.serialize_field("compare", &self.compare)?;
        }
        struct_ser.end()
    }
}
impl<'de> serde::Deserialize<'de> for OperationOptions {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "id",
            "mode",
            "side_effects",
            "sideEffects",
            "shadow_safe",
            "shadowSafe",
            "default_timeout_ms",
            "defaultTimeoutMs",
            "requires_idempotency_key",
            "requiresIdempotencyKey",
            "required_scopes",
            "requiredScopes",
            "max_request_bytes",
            "maxRequestBytes",
            "compare",
        ];

        #[allow(clippy::enum_variant_names)]
        enum GeneratedField {
            Id,
            Mode,
            SideEffects,
            ShadowSafe,
            DefaultTimeoutMs,
            RequiresIdempotencyKey,
            RequiredScopes,
            MaxRequestBytes,
            Compare,
        }
        impl<'de> serde::Deserialize<'de> for GeneratedField {
            fn deserialize<D>(deserializer: D) -> std::result::Result<GeneratedField, D::Error>
            where
                D: serde::Deserializer<'de>,
            {
                struct GeneratedVisitor;

                impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
                    type Value = GeneratedField;

                    fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                        write!(formatter, "expected one of: {:?}", &FIELDS)
                    }

                    #[allow(unused_variables)]
                    fn visit_str<E>(self, value: &str) -> std::result::Result<GeneratedField, E>
                    where
                        E: serde::de::Error,
                    {
                        match value {
                            "id" => Ok(GeneratedField::Id),
                            "mode" => Ok(GeneratedField::Mode),
                            "sideEffects" | "side_effects" => Ok(GeneratedField::SideEffects),
                            "shadowSafe" | "shadow_safe" => Ok(GeneratedField::ShadowSafe),
                            "defaultTimeoutMs" | "default_timeout_ms" => Ok(GeneratedField::DefaultTimeoutMs),
                            "requiresIdempotencyKey" | "requires_idempotency_key" => Ok(GeneratedField::RequiresIdempotencyKey),
                            "requiredScopes" | "required_scopes" => Ok(GeneratedField::RequiredScopes),
                            "maxRequestBytes" | "max_request_bytes" => Ok(GeneratedField::MaxRequestBytes),
                            "compare" => Ok(GeneratedField::Compare),
                            _ => Err(serde::de::Error::unknown_field(value, FIELDS)),
                        }
                    }
                }
                deserializer.deserialize_identifier(GeneratedVisitor)
            }
        }
        struct GeneratedVisitor;
        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = OperationOptions;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                formatter.write_str("struct polyglot.options.v1.OperationOptions")
            }

            fn visit_map<V>(self, mut map_: V) -> std::result::Result<OperationOptions, V::Error>
                where
                    V: serde::de::MapAccess<'de>,
            {
                let mut id__ = None;
                let mut mode__ = None;
                let mut side_effects__ = None;
                let mut shadow_safe__ = None;
                let mut default_timeout_ms__ = None;
                let mut requires_idempotency_key__ = None;
                let mut required_scopes__ = None;
                let mut max_request_bytes__ = None;
                let mut compare__ = None;
                while let Some(k) = map_.next_key()? {
                    match k {
                        GeneratedField::Id => {
                            if id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("id"));
                            }
                            id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Mode => {
                            if mode__.is_some() {
                                return Err(serde::de::Error::duplicate_field("mode"));
                            }
                            mode__ = Some(map_.next_value::<ExecutionMode>()? as i32);
                        }
                        GeneratedField::SideEffects => {
                            if side_effects__.is_some() {
                                return Err(serde::de::Error::duplicate_field("sideEffects"));
                            }
                            side_effects__ = Some(map_.next_value::<SideEffects>()? as i32);
                        }
                        GeneratedField::ShadowSafe => {
                            if shadow_safe__.is_some() {
                                return Err(serde::de::Error::duplicate_field("shadowSafe"));
                            }
                            shadow_safe__ = Some(map_.next_value()?);
                        }
                        GeneratedField::DefaultTimeoutMs => {
                            if default_timeout_ms__.is_some() {
                                return Err(serde::de::Error::duplicate_field("defaultTimeoutMs"));
                            }
                            default_timeout_ms__ = 
                                Some(map_.next_value::<::pbjson::private::NumberDeserialize<_>>()?.0)
                            ;
                        }
                        GeneratedField::RequiresIdempotencyKey => {
                            if requires_idempotency_key__.is_some() {
                                return Err(serde::de::Error::duplicate_field("requiresIdempotencyKey"));
                            }
                            requires_idempotency_key__ = Some(map_.next_value()?);
                        }
                        GeneratedField::RequiredScopes => {
                            if required_scopes__.is_some() {
                                return Err(serde::de::Error::duplicate_field("requiredScopes"));
                            }
                            required_scopes__ = Some(map_.next_value()?);
                        }
                        GeneratedField::MaxRequestBytes => {
                            if max_request_bytes__.is_some() {
                                return Err(serde::de::Error::duplicate_field("maxRequestBytes"));
                            }
                            max_request_bytes__ = 
                                Some(map_.next_value::<::pbjson::private::NumberDeserialize<_>>()?.0)
                            ;
                        }
                        GeneratedField::Compare => {
                            if compare__.is_some() {
                                return Err(serde::de::Error::duplicate_field("compare"));
                            }
                            compare__ = Some(map_.next_value()?);
                        }
                    }
                }
                Ok(OperationOptions {
                    id: id__.unwrap_or_default(),
                    mode: mode__.unwrap_or_default(),
                    side_effects: side_effects__.unwrap_or_default(),
                    shadow_safe: shadow_safe__.unwrap_or_default(),
                    default_timeout_ms: default_timeout_ms__.unwrap_or_default(),
                    requires_idempotency_key: requires_idempotency_key__.unwrap_or_default(),
                    required_scopes: required_scopes__.unwrap_or_default(),
                    max_request_bytes: max_request_bytes__.unwrap_or_default(),
                    compare: compare__.unwrap_or_default(),
                })
            }
        }
        deserializer.deserialize_struct("polyglot.options.v1.OperationOptions", FIELDS, GeneratedVisitor)
    }
}
impl serde::Serialize for SideEffects {
    #[allow(deprecated)]
    fn serialize<S>(&self, serializer: S) -> std::result::Result<S::Ok, S::Error>
    where
        S: serde::Serializer,
    {
        let variant = match self {
            Self::Unspecified => "SIDE_EFFECTS_UNSPECIFIED",
            Self::None => "SIDE_EFFECTS_NONE",
            Self::Idempotent => "SIDE_EFFECTS_IDEMPOTENT",
            Self::NonIdempotent => "SIDE_EFFECTS_NON_IDEMPOTENT",
        };
        serializer.serialize_str(variant)
    }
}
impl<'de> serde::Deserialize<'de> for SideEffects {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "SIDE_EFFECTS_UNSPECIFIED",
            "SIDE_EFFECTS_NONE",
            "SIDE_EFFECTS_IDEMPOTENT",
            "SIDE_EFFECTS_NON_IDEMPOTENT",
        ];

        struct GeneratedVisitor;

        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = SideEffects;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                write!(formatter, "expected one of: {:?}", &FIELDS)
            }

            fn visit_i64<E>(self, v: i64) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                i32::try_from(v)
                    .ok()
                    .and_then(|x| x.try_into().ok())
                    .ok_or_else(|| {
                        serde::de::Error::invalid_value(serde::de::Unexpected::Signed(v), &self)
                    })
            }

            fn visit_u64<E>(self, v: u64) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                i32::try_from(v)
                    .ok()
                    .and_then(|x| x.try_into().ok())
                    .ok_or_else(|| {
                        serde::de::Error::invalid_value(serde::de::Unexpected::Unsigned(v), &self)
                    })
            }

            fn visit_str<E>(self, value: &str) -> std::result::Result<Self::Value, E>
            where
                E: serde::de::Error,
            {
                match value {
                    "SIDE_EFFECTS_UNSPECIFIED" => Ok(SideEffects::Unspecified),
                    "SIDE_EFFECTS_NONE" => Ok(SideEffects::None),
                    "SIDE_EFFECTS_IDEMPOTENT" => Ok(SideEffects::Idempotent),
                    "SIDE_EFFECTS_NON_IDEMPOTENT" => Ok(SideEffects::NonIdempotent),
                    _ => Err(serde::de::Error::unknown_variant(value, FIELDS)),
                }
            }
        }
        deserializer.deserialize_any(GeneratedVisitor)
    }
}
