@extends('layouts.appfb')

@section('content')
	<table>
		@foreach ($infos as $info)
			<tr>
				<td><a href="{{$info['url']}}" target='_blank'><div style='width:150px;height:150px;background:{{ $info['picture']['backgroundImage'] }}'></div></a></td>
				<td style='padding:15px'>
					<a href="{{$info['url']}}" target='_blank'>
					{{$info['date']}}<br/><br/>
					{{$info['cat']}}<br/>
					{{$info['title']}}</a></td>
			</tr>
		@endforeach
	</table>
@endsection