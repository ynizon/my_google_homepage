<div class="col-md-1">
</div>
<div class="col-md-4">
    <div id="alarms">	
        <ul class="no-bullet">
            <li>
                <div>
                    <button type="button" class="btn btn-primary" data-toggle="modal" data-target="#addModal" id="openAlarm">
                        Ajouter une alarme
                    </button>
                    <br/>
                    <select name="radio" id="changeRadio" class="form-control btn">
                        <option value="-">-</option>
                        @foreach($radios as $radio => $url)
                            <option value="{{$url}}">{{$radio}}</option>
                        @endforeach
                    </select>
                    <br/><br/>
                </div>
            </li>
            @foreach($alarms as $alarm)
                <li>
                    <div data-alarm-id="{{$alarm->id}}" class="alarm-row">
                        @if ($alarm->status) <i class="fa fa-volume-up"></i>@else <i class="fa fa-volume-mute"></i> @endif
                        &nbsp;&nbsp;&nbsp;
                        @if ($alarm->day1) Lu @endif
                        @if ($alarm->day2) Ma @endif
                        @if ($alarm->day3) Me @endif
                        @if ($alarm->day4) Je @endif
                        @if ($alarm->day5) Ve @endif
                        @if ($alarm->day6) Sa @endif
                        @if ($alarm->day7) Di @endif
                        - {{sprintf("%02d",$alarm->hour)}}:{{sprintf("%02d",$alarm->minute)}}
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
<div class="col-md-4">
    <div id="events">
        <ul class="no-bullet">
            @foreach($events as $event)
                <li>
                    <div class="event-row">
                        {{$event['hour']}} : {{$event['summary']}}
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
<div class="col-md-1">
</div>
<script>
    $("#changeRadio").change(function(){
        let player = document.getElementById('radioPlayer');
        player.src = '/player?url='+$("#changeRadio").val();

        if ($("#changeRadio").val() == "-") {
            player.pause();
        } else {
            player.play();
        }
    });

    $(".alarm-row").unbind( "click" );
    $(".alarm-row").click(function () {
        $.ajax({
            type: "GET",
            url: '/clock/load/'+$(this).data("alarm-id"),
            success: function(data)
            {
                $('#deleteAlarm').show();
                $('#addModal').modal('show');
                $("#hour").val(data.hour);
                $("#minute").val(data.minute);
                $("#alarm_id").val(data.alarm_id);
                $("#sound").val(data.sound);
                $("#day1").prop('checked', Boolean(data.day1));
                $("#day2").prop('checked', Boolean(data.day2));
                $("#day3").prop('checked', Boolean(data.day3));
                $("#day4").prop('checked', Boolean(data.day4));
                $("#day5").prop('checked', Boolean(data.day5));
                $("#day6").prop('checked', Boolean(data.day6));
                $("#day7").prop('checked', false);
                $("#status").prop('checked', Boolean(data.status));
                $("#status-block").show();
            }
        });
    });

    alarms = [];
    @foreach($alarms as $alarm)
        @if ($alarm->status)
            alarms.push({
                day1: {{$alarm->day1}},
                day2: {{$alarm->day2}},
                day3: {{$alarm->day3}},
                day4: {{$alarm->day4}},
                day5: {{$alarm->day5}},
                day6: {{$alarm->day6}},
                day7: {{$alarm->day7}},
                hour: {{$alarm->hour}},
                minute: {{$alarm->minute}},
                sound: {{ Js::from($alarm->sound) }}
            });
        @endif
    @endforeach

    events = [];
    @foreach($events as $event)
        events.push({
            // Js::from : encode le texte pour JavaScript (un titre d'evenement ne peut pas injecter de code)
            event : {{ Js::from(str_replace("00:00","",$event['hour']).", ".html_entity_decode($event['summary'], ENT_QUOTES)) }},
            title: {{ Js::from($event['summary']) }},
            hour: {{ Js::from($event['hour']) }}
        });
    @endforeach
</script>
