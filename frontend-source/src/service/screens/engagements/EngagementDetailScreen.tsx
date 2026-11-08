import { useEffect } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Link } from '@service/components/Link'
import { ArrowLeft } from 'lucide-react'
import { usePlatform } from '@service/contexts/platform'
import { useEngagementsStore } from '@service/stores/engagements'
import type { EngagementStatus } from '@core/types/engagement'
import { useTranslation } from '@service/i18n'
import { hasLinkedRecord, linkedRecordName } from '@service/utils/linked-record'
import { ActivityDrawer } from '@service/components/ActivityDrawer'
import { RecordFlowChart } from '@service/components/RecordFlowChart'
import {
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  LoadingSpinner,
} from '@service/components/ui'

const statusLabels: Record<EngagementStatus, string> = {
  active: 'Active',
  complete: 'Complete',
  expired: 'Expired',
}

const statusColors: Record<EngagementStatus, string> = {
  active: 'status-badge status-green',
  complete: 'status-badge status-blue',
  expired: 'status-badge status-gray',
}

export function EngagementDetailScreen() {
  const { translate } = useTranslation()

  const { id } = useParams<{ id: string }>()
  const navigate = useNavigate()
  const { isWordPress } = usePlatform()

  const {
    current,
    isLoading,
    error,
    fetchOne,
    clearCurrent,
  } = useEngagementsStore()

  useEffect(() => {
    if (id) {
      fetchOne(parseInt(id))
    }

    return () => {
      clearCurrent()
    }
  }, [id, fetchOne, clearCurrent])

  const formatDate = (dateString: string) => {
    return new Date(dateString).toLocaleDateString('en-US', {
      year: 'numeric',
      month: 'long',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    })
  }

  if (isLoading) {
    return (
      <div className="flex items-center justify-center py-12">
        <LoadingSpinner />
      </div>
    )
  }

  if (error) {
    return (
      <div className="max-w-2xl">
        <div className="mb-4 p-4 bg-destructive/10 text-destructive rounded-md">
          {error}
        </div>
        {!isWordPress && (
          <Button variant="outline" onClick={() => navigate('/engagements')}>
            <ArrowLeft className="h-4 w-4 mr-2" />
            {translate('Back to Engagements')}
          </Button>
        )}
      </div>
    )
  }

  if (!current) {
    return (
      <div className="max-w-2xl">
        <p className="text-muted-foreground mb-4">{translate('Engagement not found.')}</p>
        {!isWordPress && (
          <Button variant="outline" onClick={() => navigate('/engagements')}>
            <ArrowLeft className="h-4 w-4 mr-2" />
            {translate('Back to Engagements')}
          </Button>
        )}
      </div>
    )
  }

  return (
    <div>
      <div className="flex flex-wrap items-center gap-x-4 gap-y-2 mb-6">
        {!isWordPress && (
          <Button variant="ghost" size="icon" onClick={() => navigate('/engagements')} aria-label={translate('Back')}>
            <ArrowLeft className="h-4 w-4" />
          </Button>
        )}
        <div>
          <h1 className="text-2xl font-semibold">Engagement #{current.id}</h1>
          <p className="text-muted-foreground">
            {formatDate(current.dateCreated)}
          </p>
        </div>
        <div className="ml-auto flex flex-wrap items-center gap-3">
          <span className={statusColors[current.status]}>
            {statusLabels[current.status]}
          </span>
          <ActivityDrawer
            sourceType="engagement"
            sourceId={current.id}
            contextLabel={`engagement #${current.id}`}
          />
        </div>
      </div>

      <div className="grid gap-6 xl:grid-cols-2 [&>*]:min-w-0">
        <Card className="xl:col-start-1 xl:row-start-1">
          <CardHeader>
            <CardTitle>{translate('Engagement Details')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-2 gap-4 [&_dd]:[overflow-wrap:anywhere]">
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Status')}</dt>
                <dd className="text-sm mt-1">{statusLabels[current.status]}</dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Score')}</dt>
                <dd className="text-lg font-semibold mt-1">{current.score}</dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Created Date')}</dt>
                <dd className="text-sm mt-1">{formatDate(current.dateCreated)}</dd>
              </div>
              {current.dateExpires && (
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Expires Date')}</dt>
                  <dd className="text-sm mt-1">{formatDate(current.dateExpires)}</dd>
                </div>
              )}
              {current.customerIdentifier && (
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Customer')}</dt>
                  <dd className="text-sm mt-1">{current.customerIdentifier}</dd>
                </div>
              )}
            </dl>
          </CardContent>
        </Card>

        <div className="xl:col-span-full xl:row-start-2">
          <RecordFlowChart recordType="engagement" recordId={current.id} />
        </div>

        <Card className="xl:col-start-2 xl:row-start-1">
          <CardHeader>
            <CardTitle>{translate('Related Entities')}</CardTitle>
          </CardHeader>
          <CardContent>
            <dl className="grid grid-cols-2 gap-4 [&_dd]:[overflow-wrap:anywhere]">
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Collaborator')}</dt>
                <dd className="text-sm mt-1">
                  {hasLinkedRecord(current.collaboratorName) ? (
                    <Link
                      to={`/collaborators/${current.collaboratorId}/view`}
                      className="text-primary hover:underline"
                    >
                      {current.collaboratorName}
                    </Link>
                  ) : (
                    <span className="text-muted-foreground">
                      {linkedRecordName(current.collaboratorName, 'collaborator', translate)}
                    </span>
                  )}
                </dd>
              </div>
              <div>
                <dt className="text-sm font-medium text-muted-foreground">{translate('Program')}</dt>
                <dd className="text-sm mt-1">
                  {hasLinkedRecord(current.programName) ? (
                    <Link
                      to={`/programs/${current.programId}/view`}
                      className="text-primary hover:underline"
                    >
                      {current.programName}
                    </Link>
                  ) : (
                    <span className="text-muted-foreground">
                      {linkedRecordName(current.programName, 'program', translate)}
                    </span>
                  )}
                </dd>
              </div>
              {current.conversionId && (
                <div>
                  <dt className="text-sm font-medium text-muted-foreground">{translate('Conversion')}</dt>
                  <dd className="text-sm mt-1">
                    <Link
                      to={`/conversions/${current.conversionId}`}
                      className="text-primary hover:underline font-mono"
                    >
                      #{current.conversionId}
                    </Link>
                  </dd>
                </div>
              )}
            </dl>
          </CardContent>
        </Card>
      </div>

      {!isWordPress && (
        <div className="mt-6">
          <Button variant="outline" onClick={() => navigate('/engagements')}>
            <ArrowLeft className="h-4 w-4 mr-2" />
            {translate('Back to Engagements')}
          </Button>
        </div>
      )}
    </div>
  )
}
