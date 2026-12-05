// @generated
impl serde::Serialize for Completion {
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
        if !self.request_id.is_empty() {
            len += 1;
        }
        if !self.operation.is_empty() {
            len += 1;
        }
        if !self.contract_version.is_empty() {
            len += 1;
        }
        if self.context.is_some() {
            len += 1;
        }
        if self.completed_at.is_some() {
            len += 1;
        }
        if self.outcome.is_some() {
            len += 1;
        }
        let mut struct_ser = serializer.serialize_struct("polyglot.envelope.v1.Completion", len)?;
        if !self.id.is_empty() {
            struct_ser.serialize_field("id", &self.id)?;
        }
        if !self.request_id.is_empty() {
            struct_ser.serialize_field("requestId", &self.request_id)?;
        }
        if !self.operation.is_empty() {
            struct_ser.serialize_field("operation", &self.operation)?;
        }
        if !self.contract_version.is_empty() {
            struct_ser.serialize_field("contractVersion", &self.contract_version)?;
        }
        if let Some(v) = self.context.as_ref() {
            struct_ser.serialize_field("context", v)?;
        }
        if let Some(v) = self.completed_at.as_ref() {
            struct_ser.serialize_field("completedAt", v)?;
        }
        if let Some(v) = self.outcome.as_ref() {
            match v {
                completion::Outcome::Result(v) => {
                    struct_ser.serialize_field("result", v)?;
                }
                completion::Outcome::Error(v) => {
                    struct_ser.serialize_field("error", v)?;
                }
            }
        }
        struct_ser.end()
    }
}
impl<'de> serde::Deserialize<'de> for Completion {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "id",
            "request_id",
            "requestId",
            "operation",
            "contract_version",
            "contractVersion",
            "context",
            "completed_at",
            "completedAt",
            "result",
            "error",
        ];

        #[allow(clippy::enum_variant_names)]
        enum GeneratedField {
            Id,
            RequestId,
            Operation,
            ContractVersion,
            Context,
            CompletedAt,
            Result,
            Error,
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
                            "requestId" | "request_id" => Ok(GeneratedField::RequestId),
                            "operation" => Ok(GeneratedField::Operation),
                            "contractVersion" | "contract_version" => Ok(GeneratedField::ContractVersion),
                            "context" => Ok(GeneratedField::Context),
                            "completedAt" | "completed_at" => Ok(GeneratedField::CompletedAt),
                            "result" => Ok(GeneratedField::Result),
                            "error" => Ok(GeneratedField::Error),
                            _ => Err(serde::de::Error::unknown_field(value, FIELDS)),
                        }
                    }
                }
                deserializer.deserialize_identifier(GeneratedVisitor)
            }
        }
        struct GeneratedVisitor;
        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = Completion;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                formatter.write_str("struct polyglot.envelope.v1.Completion")
            }

            fn visit_map<V>(self, mut map_: V) -> std::result::Result<Completion, V::Error>
                where
                    V: serde::de::MapAccess<'de>,
            {
                let mut id__ = None;
                let mut request_id__ = None;
                let mut operation__ = None;
                let mut contract_version__ = None;
                let mut context__ = None;
                let mut completed_at__ = None;
                let mut outcome__ = None;
                while let Some(k) = map_.next_key()? {
                    match k {
                        GeneratedField::Id => {
                            if id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("id"));
                            }
                            id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::RequestId => {
                            if request_id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("requestId"));
                            }
                            request_id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Operation => {
                            if operation__.is_some() {
                                return Err(serde::de::Error::duplicate_field("operation"));
                            }
                            operation__ = Some(map_.next_value()?);
                        }
                        GeneratedField::ContractVersion => {
                            if contract_version__.is_some() {
                                return Err(serde::de::Error::duplicate_field("contractVersion"));
                            }
                            contract_version__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Context => {
                            if context__.is_some() {
                                return Err(serde::de::Error::duplicate_field("context"));
                            }
                            context__ = map_.next_value()?;
                        }
                        GeneratedField::CompletedAt => {
                            if completed_at__.is_some() {
                                return Err(serde::de::Error::duplicate_field("completedAt"));
                            }
                            completed_at__ = map_.next_value()?;
                        }
                        GeneratedField::Result => {
                            if outcome__.is_some() {
                                return Err(serde::de::Error::duplicate_field("result"));
                            }
                            outcome__ = map_.next_value::<::std::option::Option<_>>()?.map(completion::Outcome::Result)
;
                        }
                        GeneratedField::Error => {
                            if outcome__.is_some() {
                                return Err(serde::de::Error::duplicate_field("error"));
                            }
                            outcome__ = map_.next_value::<::std::option::Option<_>>()?.map(completion::Outcome::Error)
;
                        }
                    }
                }
                Ok(Completion {
                    id: id__.unwrap_or_default(),
                    request_id: request_id__.unwrap_or_default(),
                    operation: operation__.unwrap_or_default(),
                    contract_version: contract_version__.unwrap_or_default(),
                    context: context__,
                    completed_at: completed_at__,
                    outcome: outcome__,
                })
            }
        }
        deserializer.deserialize_struct("polyglot.envelope.v1.Completion", FIELDS, GeneratedVisitor)
    }
}
impl serde::Serialize for Envelope {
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
        if !self.operation.is_empty() {
            len += 1;
        }
        if !self.contract_version.is_empty() {
            len += 1;
        }
        if self.context.is_some() {
            len += 1;
        }
        if self.created_at.is_some() {
            len += 1;
        }
        if self.max_attempts != 0 {
            len += 1;
        }
        if self.payload.is_some() {
            len += 1;
        }
        let mut struct_ser = serializer.serialize_struct("polyglot.envelope.v1.Envelope", len)?;
        if !self.id.is_empty() {
            struct_ser.serialize_field("id", &self.id)?;
        }
        if !self.operation.is_empty() {
            struct_ser.serialize_field("operation", &self.operation)?;
        }
        if !self.contract_version.is_empty() {
            struct_ser.serialize_field("contractVersion", &self.contract_version)?;
        }
        if let Some(v) = self.context.as_ref() {
            struct_ser.serialize_field("context", v)?;
        }
        if let Some(v) = self.created_at.as_ref() {
            struct_ser.serialize_field("createdAt", v)?;
        }
        if self.max_attempts != 0 {
            struct_ser.serialize_field("maxAttempts", &self.max_attempts)?;
        }
        if let Some(v) = self.payload.as_ref() {
            struct_ser.serialize_field("payload", v)?;
        }
        struct_ser.end()
    }
}
impl<'de> serde::Deserialize<'de> for Envelope {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "id",
            "operation",
            "contract_version",
            "contractVersion",
            "context",
            "created_at",
            "createdAt",
            "max_attempts",
            "maxAttempts",
            "payload",
        ];

        #[allow(clippy::enum_variant_names)]
        enum GeneratedField {
            Id,
            Operation,
            ContractVersion,
            Context,
            CreatedAt,
            MaxAttempts,
            Payload,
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
                            "operation" => Ok(GeneratedField::Operation),
                            "contractVersion" | "contract_version" => Ok(GeneratedField::ContractVersion),
                            "context" => Ok(GeneratedField::Context),
                            "createdAt" | "created_at" => Ok(GeneratedField::CreatedAt),
                            "maxAttempts" | "max_attempts" => Ok(GeneratedField::MaxAttempts),
                            "payload" => Ok(GeneratedField::Payload),
                            _ => Err(serde::de::Error::unknown_field(value, FIELDS)),
                        }
                    }
                }
                deserializer.deserialize_identifier(GeneratedVisitor)
            }
        }
        struct GeneratedVisitor;
        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = Envelope;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                formatter.write_str("struct polyglot.envelope.v1.Envelope")
            }

            fn visit_map<V>(self, mut map_: V) -> std::result::Result<Envelope, V::Error>
                where
                    V: serde::de::MapAccess<'de>,
            {
                let mut id__ = None;
                let mut operation__ = None;
                let mut contract_version__ = None;
                let mut context__ = None;
                let mut created_at__ = None;
                let mut max_attempts__ = None;
                let mut payload__ = None;
                while let Some(k) = map_.next_key()? {
                    match k {
                        GeneratedField::Id => {
                            if id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("id"));
                            }
                            id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Operation => {
                            if operation__.is_some() {
                                return Err(serde::de::Error::duplicate_field("operation"));
                            }
                            operation__ = Some(map_.next_value()?);
                        }
                        GeneratedField::ContractVersion => {
                            if contract_version__.is_some() {
                                return Err(serde::de::Error::duplicate_field("contractVersion"));
                            }
                            contract_version__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Context => {
                            if context__.is_some() {
                                return Err(serde::de::Error::duplicate_field("context"));
                            }
                            context__ = map_.next_value()?;
                        }
                        GeneratedField::CreatedAt => {
                            if created_at__.is_some() {
                                return Err(serde::de::Error::duplicate_field("createdAt"));
                            }
                            created_at__ = map_.next_value()?;
                        }
                        GeneratedField::MaxAttempts => {
                            if max_attempts__.is_some() {
                                return Err(serde::de::Error::duplicate_field("maxAttempts"));
                            }
                            max_attempts__ = 
                                Some(map_.next_value::<::pbjson::private::NumberDeserialize<_>>()?.0)
                            ;
                        }
                        GeneratedField::Payload => {
                            if payload__.is_some() {
                                return Err(serde::de::Error::duplicate_field("payload"));
                            }
                            payload__ = map_.next_value()?;
                        }
                    }
                }
                Ok(Envelope {
                    id: id__.unwrap_or_default(),
                    operation: operation__.unwrap_or_default(),
                    contract_version: contract_version__.unwrap_or_default(),
                    context: context__,
                    created_at: created_at__,
                    max_attempts: max_attempts__.unwrap_or_default(),
                    payload: payload__,
                })
            }
        }
        deserializer.deserialize_struct("polyglot.envelope.v1.Envelope", FIELDS, GeneratedVisitor)
    }
}
impl serde::Serialize for ExecutionContext {
    #[allow(deprecated)]
    fn serialize<S>(&self, serializer: S) -> std::result::Result<S::Ok, S::Error>
    where
        S: serde::Serializer,
    {
        use serde::ser::SerializeStruct;
        let mut len = 0;
        if !self.correlation_id.is_empty() {
            len += 1;
        }
        if !self.traceparent.is_empty() {
            len += 1;
        }
        if !self.tenant_id.is_empty() {
            len += 1;
        }
        if !self.caller_service.is_empty() {
            len += 1;
        }
        if !self.actor_token.is_empty() {
            len += 1;
        }
        if self.deadline.is_some() {
            len += 1;
        }
        if !self.idempotency_key.is_empty() {
            len += 1;
        }
        if !self.locale.is_empty() {
            len += 1;
        }
        if !self.timezone.is_empty() {
            len += 1;
        }
        if !self.causation_id.is_empty() {
            len += 1;
        }
        let mut struct_ser = serializer.serialize_struct("polyglot.envelope.v1.ExecutionContext", len)?;
        if !self.correlation_id.is_empty() {
            struct_ser.serialize_field("correlationId", &self.correlation_id)?;
        }
        if !self.traceparent.is_empty() {
            struct_ser.serialize_field("traceparent", &self.traceparent)?;
        }
        if !self.tenant_id.is_empty() {
            struct_ser.serialize_field("tenantId", &self.tenant_id)?;
        }
        if !self.caller_service.is_empty() {
            struct_ser.serialize_field("callerService", &self.caller_service)?;
        }
        if !self.actor_token.is_empty() {
            struct_ser.serialize_field("actorToken", &self.actor_token)?;
        }
        if let Some(v) = self.deadline.as_ref() {
            struct_ser.serialize_field("deadline", v)?;
        }
        if !self.idempotency_key.is_empty() {
            struct_ser.serialize_field("idempotencyKey", &self.idempotency_key)?;
        }
        if !self.locale.is_empty() {
            struct_ser.serialize_field("locale", &self.locale)?;
        }
        if !self.timezone.is_empty() {
            struct_ser.serialize_field("timezone", &self.timezone)?;
        }
        if !self.causation_id.is_empty() {
            struct_ser.serialize_field("causationId", &self.causation_id)?;
        }
        struct_ser.end()
    }
}
impl<'de> serde::Deserialize<'de> for ExecutionContext {
    #[allow(deprecated)]
    fn deserialize<D>(deserializer: D) -> std::result::Result<Self, D::Error>
    where
        D: serde::Deserializer<'de>,
    {
        const FIELDS: &[&str] = &[
            "correlation_id",
            "correlationId",
            "traceparent",
            "tenant_id",
            "tenantId",
            "caller_service",
            "callerService",
            "actor_token",
            "actorToken",
            "deadline",
            "idempotency_key",
            "idempotencyKey",
            "locale",
            "timezone",
            "causation_id",
            "causationId",
        ];

        #[allow(clippy::enum_variant_names)]
        enum GeneratedField {
            CorrelationId,
            Traceparent,
            TenantId,
            CallerService,
            ActorToken,
            Deadline,
            IdempotencyKey,
            Locale,
            Timezone,
            CausationId,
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
                            "correlationId" | "correlation_id" => Ok(GeneratedField::CorrelationId),
                            "traceparent" => Ok(GeneratedField::Traceparent),
                            "tenantId" | "tenant_id" => Ok(GeneratedField::TenantId),
                            "callerService" | "caller_service" => Ok(GeneratedField::CallerService),
                            "actorToken" | "actor_token" => Ok(GeneratedField::ActorToken),
                            "deadline" => Ok(GeneratedField::Deadline),
                            "idempotencyKey" | "idempotency_key" => Ok(GeneratedField::IdempotencyKey),
                            "locale" => Ok(GeneratedField::Locale),
                            "timezone" => Ok(GeneratedField::Timezone),
                            "causationId" | "causation_id" => Ok(GeneratedField::CausationId),
                            _ => Err(serde::de::Error::unknown_field(value, FIELDS)),
                        }
                    }
                }
                deserializer.deserialize_identifier(GeneratedVisitor)
            }
        }
        struct GeneratedVisitor;
        impl<'de> serde::de::Visitor<'de> for GeneratedVisitor {
            type Value = ExecutionContext;

            fn expecting(&self, formatter: &mut std::fmt::Formatter<'_>) -> std::fmt::Result {
                formatter.write_str("struct polyglot.envelope.v1.ExecutionContext")
            }

            fn visit_map<V>(self, mut map_: V) -> std::result::Result<ExecutionContext, V::Error>
                where
                    V: serde::de::MapAccess<'de>,
            {
                let mut correlation_id__ = None;
                let mut traceparent__ = None;
                let mut tenant_id__ = None;
                let mut caller_service__ = None;
                let mut actor_token__ = None;
                let mut deadline__ = None;
                let mut idempotency_key__ = None;
                let mut locale__ = None;
                let mut timezone__ = None;
                let mut causation_id__ = None;
                while let Some(k) = map_.next_key()? {
                    match k {
                        GeneratedField::CorrelationId => {
                            if correlation_id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("correlationId"));
                            }
                            correlation_id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Traceparent => {
                            if traceparent__.is_some() {
                                return Err(serde::de::Error::duplicate_field("traceparent"));
                            }
                            traceparent__ = Some(map_.next_value()?);
                        }
                        GeneratedField::TenantId => {
                            if tenant_id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("tenantId"));
                            }
                            tenant_id__ = Some(map_.next_value()?);
                        }
                        GeneratedField::CallerService => {
                            if caller_service__.is_some() {
                                return Err(serde::de::Error::duplicate_field("callerService"));
                            }
                            caller_service__ = Some(map_.next_value()?);
                        }
                        GeneratedField::ActorToken => {
                            if actor_token__.is_some() {
                                return Err(serde::de::Error::duplicate_field("actorToken"));
                            }
                            actor_token__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Deadline => {
                            if deadline__.is_some() {
                                return Err(serde::de::Error::duplicate_field("deadline"));
                            }
                            deadline__ = map_.next_value()?;
                        }
                        GeneratedField::IdempotencyKey => {
                            if idempotency_key__.is_some() {
                                return Err(serde::de::Error::duplicate_field("idempotencyKey"));
                            }
                            idempotency_key__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Locale => {
                            if locale__.is_some() {
                                return Err(serde::de::Error::duplicate_field("locale"));
                            }
                            locale__ = Some(map_.next_value()?);
                        }
                        GeneratedField::Timezone => {
                            if timezone__.is_some() {
                                return Err(serde::de::Error::duplicate_field("timezone"));
                            }
                            timezone__ = Some(map_.next_value()?);
                        }
                        GeneratedField::CausationId => {
                            if causation_id__.is_some() {
                                return Err(serde::de::Error::duplicate_field("causationId"));
                            }
                            causation_id__ = Some(map_.next_value()?);
                        }
                    }
                }
                Ok(ExecutionContext {
                    correlation_id: correlation_id__.unwrap_or_default(),
                    traceparent: traceparent__.unwrap_or_default(),
                    tenant_id: tenant_id__.unwrap_or_default(),
                    caller_service: caller_service__.unwrap_or_default(),
                    actor_token: actor_token__.unwrap_or_default(),
                    deadline: deadline__,
                    idempotency_key: idempotency_key__.unwrap_or_default(),
                    locale: locale__.unwrap_or_default(),
                    timezone: timezone__.unwrap_or_default(),
                    causation_id: causation_id__.unwrap_or_default(),
                })
            }
        }
        deserializer.deserialize_struct("polyglot.envelope.v1.ExecutionContext", FIELDS, GeneratedVisitor)
    }
}
